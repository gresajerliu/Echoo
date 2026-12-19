<?php
/**
 * =====================================================================
 * ECHOO · backend/lib/actions.php — what each API action actually does
 * ---------------------------------------------------------------------
 * WHAT:  One function per action listed in backend/routes.php. Each gets
 *          $in   = the clean JSON the frontend sent
 *          $user = the logged-in user row (already checked by the router)
 *        and returns ['message' => text for the toast] (optionally 'data').
 *        After it returns, api/index.php sends back the fresh state.
 * WHY:   This is where the old localStorage code from main.js now lives,
 *        but safely on the server: validate first (Java 9), check that the
 *        user OWNS what they change (Java 8), use transactions so a change
 *        happens completely or not at all (Java 5/6), and never trust IDs
 *        or roles sent by the browser.
 * COURSE: every week meets here —
 *        Java 1/3 helpers, Java 2/4 files, Java 5 PDO + procedures,
 *        Java 6 triggers fire on these INSERT/UPDATE/DELETEs, Java 7
 *        encryption + password hashing, Java 8 sessions/ownership,
 *        Java 9 validation, Java 10 exceptions, Java 12 status codes.
 * CONNECTS TO: called only by api/index.php through routes.php.
 *        Each function names the main.js code that calls it.
 * =====================================================================
 */
declare(strict_types=1);

/* ----------------------------- small guards -------------------------- */

/** 404 unless the book exists; returns the row. */
function echoo_require_book(string $id): array
{
    $book = $id === '' ? null : echoo_get_book($id);
    if ($book === null) {
        throw new EchooHttpException(404, 'That listing no longer exists.');
    }
    return $book;
}

/** 403 unless $user is the seller of $book — sellers may change only their own books. */
function echoo_require_owner(array $book, array $user): void
{
    if ($book['seller_id'] !== $user['id']) {
        throw new EchooHttpException(403, 'You can only edit your own listings.');
    }
}

/**
 * Runs $work inside a transaction: COMMIT if it finishes, ROLLBACK if it
 * throws (Java 5/6 — the QA scripts used ROLLBACK the same way).
 */
function echoo_transaction(callable $work): mixed
{
    $db = echoo_db();
    $db->beginTransaction();
    try {
        $result = $work($db);
        $db->commit();
        return $result;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

/**
 * Deletes a book AND its photo files. Done row-by-row (not with ON DELETE
 * CASCADE from users) because MySQL does not fire triggers for cascaded
 * deletes — this way trg_books_ad writes the audit line every time.
 */
function echoo_delete_book_with_files(PDO $db, string $bookId): void
{
    $files = echoo_images_by_book($bookId)[$bookId] ?? [];
    $db->prepare('DELETE FROM books WHERE id = :id')->execute(['id' => $bookId]);
    foreach ($files as $file) {
        echoo_delete_upload($file);
    }
}

/* -------------------------------- read -------------------------------- */

/** GET state — main.js/store.js on page load. The router adds the state. */
function echoo_action_state(array $in, ?array $user): array
{
    return [];
}

/**
 * GET books.search — the Explore page. Search, filters and sorting run in
 * MySQL now (they used to run in JavaScript over every book).
 * Java 5 (SELECT with prepared statements), Java 8 (safe search),
 * Java 9 (every filter validated / whitelisted first).
 */
function echoo_action_books_search(array $in, ?array $user): array
{
    return ['data' => echoo_search_books(echoo_validate_search($in)), 'state' => false];
}

/** GET admin.audit — trigger history (Java 6). */
function echoo_action_admin_audit(array $in, ?array $user): array
{
    $limit = filter_var($in['limit'] ?? 100, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500, 'default' => 100]]);
    return ['data' => echoo_audit_history((int)$limit), 'state' => false];
}

/** GET admin.stats — numbers from sp_marketplace_stats (Java 5). */
function echoo_action_admin_stats(array $in, ?array $user): array
{
    return ['data' => echoo_marketplace_stats(), 'state' => false];
}

/* ------------------------------- account ------------------------------ */

/** POST auth.login — main.js: login form and the three demo buttons. */
function echoo_action_login(array $in, ?array $user): array
{
    $data = echoo_validate_login($in);
    $row = echoo_attempt_login($data['email'], $data['password'], $data['remember']);
    $first = explode(' ', (string)$row['name'])[0];
    return ['message' => "Welcome back, {$first}.", 'data' => ['role' => $row['role']]];
}

/** POST auth.register — main.js: register form. */
function echoo_action_register(array $in, ?array $user): array
{
    $data = echoo_validate_register($in);
    $db = echoo_db();
    $count = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $id = echoo_new_id('u');
    try {
        $db->prepare(
            'INSERT INTO users (id, name, email, password_hash, role, university, faculty, program, bio, initials, color, joined)
             VALUES (:id, :name, :email, :hash, :role, :university, :faculty, :program, :bio, :initials, :color, :joined)'
        )->execute([
            'id' => $id, 'name' => $data['name'], 'email' => $data['email'],
            'hash' => echoo_hash_password($data['password']),   // Java 7: only the hash is stored
            'role' => $data['role'], 'university' => $data['university'],
            'faculty' => $data['faculty'], 'program' => $data['program'],
            'bio' => 'New to Echoo and ready for another chapter.',
            'initials' => echoo_initials($data['name']), 'color' => echoo_color_for($count),
            'joined' => echoo_today(),
        ]);
    } catch (PDOException $e) {
        // 23000 = duplicate key → the UNIQUE email index caught it.
        if ($e->getCode() === '23000') {
            throw new EchooValidationException(['email' => 'There is already an account with that email.']);
        }
        throw $e;
    }
    echoo_start_user_session($id);
    echoo_issue_remember_token($id);
    return ['message' => "Your {$data['role']} account is ready.", 'data' => ['role' => $data['role']]];
}

/** POST auth.logout — main.js: logout(). */
function echoo_action_logout(array $in, ?array $user): array
{
    echoo_logout();
    return ['message' => 'You are signed out.'];
}

/** POST profile.save — main.js: profile edit form (+ optional new photo). */
function echoo_action_profile_save(array $in, ?array $user): array
{
    $data = echoo_validate_profile($in);
    $avatarFile = $user['avatar_file'];
    $oldAvatar = null;
    if ($data['avatar'] !== null && echoo_upload_name_from_url($data['avatar']) === null) {
        // A new photo (data URL) → store it, remember the old one to delete.
        $avatarFile = echoo_store_image_data_url($data['avatar']);
        $oldAvatar = $user['avatar_file'];
    }
    echoo_db()->prepare(
        'UPDATE users SET name = :name, university = :university, faculty = :faculty,
                program = :program, bio = :bio, initials = :initials, avatar_file = :avatar
         WHERE id = :id'
    )->execute([
        'name' => $data['name'], 'university' => $data['university'], 'faculty' => $data['faculty'],
        'program' => $data['program'], 'bio' => $data['bio'], 'initials' => echoo_initials($data['name']),
        'avatar' => $avatarFile, 'id' => $user['id'],
    ]);
    echoo_delete_upload($oldAvatar);
    return ['message' => 'Your profile has been updated.'];
}

/** POST role.switch — main.js: "switch-role" and header "Sell" for buyers. */
function echoo_action_role_switch(array $in, ?array $user): array
{
    $role = echoo_field($in, 'role');
    if ($user['role'] === 'admin') {
        throw new EchooHttpException(403, 'Admin accounts keep the admin role.');
    }
    if (!in_array($role, ['buyer', 'seller'], true)) {
        throw new EchooValidationException(['role' => 'Choose buyer or seller.']);
    }
    echoo_db()->prepare('UPDATE users SET role = :r WHERE id = :id')->execute(['r' => $role, 'id' => $user['id']]);
    return ['message' => $role === 'seller' ? 'Your account is ready to list a book.' : 'Switched to your buyer experience.'];
}

/* -------------------------------- buying ------------------------------ */

/** POST book.view — main.js render() when a book page opens. Keeps the last 8. */
function echoo_action_book_view(array $in, ?array $user): array
{
    $book = echoo_require_book(echoo_field($in, 'id'));
    $db = echoo_db();
    // INSERT ... ON DUPLICATE KEY UPDATE: first view inserts, later views move it to the top.
    $db->prepare(
        'INSERT INTO book_views (user_id, book_id, viewed_at) VALUES (:u, :b, :t)
         ON DUPLICATE KEY UPDATE viewed_at = VALUES(viewed_at)'
    )->execute(['u' => $user['id'], 'b' => $book['id'], 't' => echoo_now_utc()]);
    // Trim to the 8 most recent (same limit as the old frontend).
    $stmt = $db->prepare('SELECT book_id FROM book_views WHERE user_id = :u ORDER BY viewed_at DESC LIMIT 100 OFFSET 8');
    $stmt->execute(['u' => $user['id']]);
    $del = $db->prepare('DELETE FROM book_views WHERE user_id = :u AND book_id = :b');
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $old) {
        $del->execute(['u' => $user['id'], 'b' => $old]);
    }
    return [];
}

/** POST favorite.toggle — main.js setFavorite(). */
function echoo_action_favorite_toggle(array $in, ?array $user): array
{
    $book = echoo_require_book(echoo_field($in, 'id'));
    $db = echoo_db();
    $stmt = $db->prepare('DELETE FROM favorites WHERE user_id = :u AND book_id = :b');
    $stmt->execute(['u' => $user['id'], 'b' => $book['id']]);
    if ($stmt->rowCount() > 0) {
        return ['message' => 'Removed from your favorites.', 'data' => ['saved' => false]];
    }
    $db->prepare('INSERT INTO favorites (user_id, book_id) VALUES (:u, :b)')->execute(['u' => $user['id'], 'b' => $book['id']]);
    return ['message' => 'Saved to your favorites.', 'data' => ['saved' => true]];
}

/** POST message.send — main.js chat form. Text is encrypted before INSERT (Java 7). */
function echoo_action_message_send(array $in, ?array $user): array
{
    $data = echoo_validate_message($in);
    if ($data['to'] === $user['id']) {
        throw new EchooValidationException(['to' => 'You cannot message yourself.']);
    }
    $to = echoo_find_user_by_id($data['to']);
    if ($to === null || (int)$to['active'] !== 1) {
        throw new EchooHttpException(404, 'That student is no longer on Echoo.');
    }
    if ($data['bookId'] !== null && echoo_get_book($data['bookId']) === null) {
        $data['bookId'] = null; // the listing was deleted meanwhile; still send the message
    }
    $db = echoo_db();
    $thread = $data['thread'];
    if ($thread !== null) {
        // You may only continue a thread you are already part of.
        $stmt = $db->prepare('SELECT COUNT(*) FROM messages WHERE thread_id = :t AND (from_id = :u1 OR to_id = :u2)');
        $stmt->execute(['t' => $thread, 'u1' => $user['id'], 'u2' => $user['id']]);
        if ((int)$stmt->fetchColumn() === 0) {
            $thread = null;
        }
    }
    $thread ??= echoo_new_id('t');
    $db->prepare(
        'INSERT INTO messages (id, thread_id, from_id, to_id, book_id, body_encrypted, sent_at)
         VALUES (:id, :t, :f, :to, :b, :body, :at)'
    )->execute([
        'id' => echoo_new_id('m'), 't' => $thread, 'f' => $user['id'], 'to' => $to['id'],
        'b' => $data['bookId'], 'body' => echoo_encrypt($data['text']), 'at' => echoo_now_utc(),
    ]);
    return ['message' => 'Message sent to your fellow student.', 'data' => ['thread' => $thread]];
}

/** POST report.create — main.js "report-book". */
function echoo_action_report_create(array $in, ?array $user): array
{
    $data = echoo_validate_report($in);
    $book = echoo_require_book($data['bookId']);
    echoo_db()->prepare(
        'INSERT INTO reports (id, book_id, reporter_id, reason, created_on) VALUES (:id, :b, :u, :r, :d)'
    )->execute(['id' => echoo_new_id('r'), 'b' => $book['id'], 'u' => $user['id'], 'r' => $data['reason'], 'd' => echoo_today()]);
    return ['message' => 'Report sent for review.'];
}

/* -------------------------------- selling ----------------------------- */

/**
 * POST book.save — main.js "book" form (add AND edit).
 * Photos: the list sent is the final list. Each entry is either the URL of
 * a photo this book already has (kept) or a new data URL (stored). Photos
 * that disappeared from the list are deleted from disk.
 */
function echoo_action_book_save(array $in, ?array $user): array
{
    $data = echoo_validate_book($in, echoo_category_ids());
    $id = echoo_field($in, 'id');
    $old = null;
    if ($id !== '') {
        $old = echoo_require_book($id);
        echoo_require_owner($old, $user);
    }
    $oldFiles = $old ? (echoo_images_by_book($old['id'])[$old['id']] ?? []) : [];

    // Store new photos first (outside the transaction: files are not rolled back,
    // so on failure we delete them again below).
    $finalFiles = [];
    $newFiles = [];
    try {
        foreach ($data['images'] as $image) {
            $existing = echoo_upload_name_from_url($image);
            if ($existing !== null) {
                if (in_array($existing, $oldFiles, true)) {
                    $finalFiles[] = $existing;   // keep a photo this book already had
                }
                continue;                        // ignore URLs of other books' photos
            }
            $name = echoo_store_image_data_url($image);
            $newFiles[] = $name;
            $finalFiles[] = $name;
        }

        $bookId = $old['id'] ?? echoo_new_id('b');
        echoo_transaction(function (PDO $db) use ($data, $old, $bookId, $user, $finalFiles): void {
            $values = [
                'title' => $data['title'], 'author' => $data['author'], 'isbn' => $data['isbn'],
                'category' => $data['category'], 'description' => $data['description'],
                'price' => $data['price'], 'original' => $data['originalPrice'],
                'condition' => $data['condition'], 'university' => $data['university'],
                'faculty' => $data['faculty'], 'program' => $data['program'], 'course' => $data['course'],
                'level' => $data['level'] ?? ($old['level'] ?? null), 'id' => $bookId,
            ];
            if ($old) {
                // trg_books_au records the old and new title/price/status (Java 6).
                $db->prepare(
                    'UPDATE books SET title = :title, author = :author, isbn = :isbn, category_id = :category,
                        description = :description, price = :price, original_price = :original,
                        book_condition = :condition, university = :university, faculty = :faculty,
                        program = :program, course = :course, level = :level
                     WHERE id = :id'
                )->execute($values);
            } else {
                // trg_books_ai records the new listing (Java 6).
                $db->prepare(
                    'INSERT INTO books (id, seller_id, title, author, isbn, category_id, description, price,
                        original_price, book_condition, status, university, faculty, program, course, level,
                        listed_on, cover, featured)
                     VALUES (:id, :seller, :title, :author, :isbn, :category, :description, :price,
                        :original, :condition, \'Available\', :university, :faculty, :program, :course, :level,
                        :listed, :cover, 0)'
                )->execute($values + [
                    'seller' => $user['id'], 'listed' => echoo_today(), 'cover' => echoo_cover_for($data['category']),
                ]);
            }
            $db->prepare('DELETE FROM book_images WHERE book_id = :id')->execute(['id' => $bookId]);
            $insert = $db->prepare('INSERT INTO book_images (book_id, file_name, position) VALUES (:b, :f, :p)');
            foreach ($finalFiles as $position => $file) {
                $insert->execute(['b' => $bookId, 'f' => $file, 'p' => $position]);
            }
        });
    } catch (Throwable $e) {
        foreach ($newFiles as $file) {
            echoo_delete_upload($file); // undo stored photos if the save failed
        }
        throw $e;
    }

    // Photos removed during editing are deleted from disk only after the commit.
    foreach (array_diff($oldFiles, $finalFiles) as $file) {
        echoo_delete_upload($file);
    }
    return ['message' => $old ? 'Your listing has been updated.' : 'Your book is on the shelf.', 'data' => ['id' => $bookId]];
}

/** POST book.status — main.js status <select> and the Sold/Available toggle. */
function echoo_action_book_status(array $in, ?array $user): array
{
    $book = echoo_require_book(echoo_field($in, 'id'));
    echoo_require_owner($book, $user);
    $status = echoo_field($in, 'status');
    if (!in_array($status, ECHOO_STATUSES, true)) {
        throw new EchooValidationException(['status' => 'Choose Available, Reserved or Sold.']);
    }
    echoo_db()->prepare('UPDATE books SET status = :s WHERE id = :id')->execute(['s' => $status, 'id' => $book['id']]);
    return ['message' => 'Listing marked ' . strtolower($status) . '.'];
}

/** POST book.delete — main.js "delete-book" (seller's own listing). */
function echoo_action_book_delete(array $in, ?array $user): array
{
    $book = echoo_require_book(echoo_field($in, 'id'));
    echoo_require_owner($book, $user);
    echoo_transaction(fn(PDO $db) => echoo_delete_book_with_files($db, $book['id']));
    return ['message' => 'Listing deleted.'];
}

/* --------------------------------- admin ------------------------------ */

/** POST report.resolve — admin → Reports. */
function echoo_action_report_resolve(array $in, ?array $user): array
{
    echoo_db()->prepare('UPDATE reports SET resolved = 1 WHERE id = :id')->execute(['id' => echoo_field($in, 'id')]);
    return ['message' => 'Report resolved.'];
}

/** POST admin.book.delete — admin removes any listing. */
function echoo_action_admin_book_delete(array $in, ?array $user): array
{
    $book = echoo_require_book(echoo_field($in, 'id'));
    echoo_transaction(fn(PDO $db) => echoo_delete_book_with_files($db, $book['id']));
    return ['message' => 'Listing removed from the marketplace.'];
}

/**
 * POST admin.user.delete — admin removes a student and their listings.
 * Uses sp_count_user_listings with an OUT parameter (Java 5) for the message.
 */
function echoo_action_admin_user_delete(array $in, ?array $user): array
{
    $id = echoo_field($in, 'id');
    if ($id === $user['id']) {
        throw new EchooHttpException(409, 'You cannot remove your own admin account.');
    }
    $target = echoo_find_user_by_id($id);
    if ($target === null) {
        throw new EchooHttpException(404, 'That account no longer exists.');
    }
    $db = echoo_db();
    $db->prepare('CALL sp_count_user_listings(:id, @total)')->execute(['id' => $id]);
    $total = (int)$db->query('SELECT @total')->fetchColumn();

    echoo_transaction(function (PDO $db) use ($id): void {
        $stmt = $db->prepare('SELECT id FROM books WHERE seller_id = :id');
        $stmt->execute(['id' => $id]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $bookId) {
            echoo_delete_book_with_files($db, (string)$bookId); // audited one by one
        }
        $db->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $id]);
    });
    echoo_delete_upload($target['avatar_file']);
    $plural = $total === 1 ? 'listing' : 'listings';
    return ['message' => "Student account removed with {$total} {$plural}."];
}

/** POST category.add — admin → Subjects → Add. */
function echoo_action_category_add(array $in, ?array $user): array
{
    $name = echoo_validate_category_name($in);
    $base = echoo_slug($name);
    $existing = echoo_category_ids();
    $slug = $base;
    for ($n = 2; in_array($slug, $existing, true); $n++) {
        $slug = $base . '-' . $n; // "law" taken → "law-2"
    }
    $db = echoo_db();
    // New subjects go to the end of the list (MySQL can't read and insert
    // the same table in one VALUES clause, so we ask for the max first).
    $next = (int)$db->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM categories')->fetchColumn();
    $db->prepare(
        'INSERT INTO categories (id, name, icon, sort_order) VALUES (:id, :name, \'bi-journal-bookmark\', :pos)'
    )->execute(['id' => $slug, 'name' => $name, 'pos' => $next]);
    return ['message' => 'Subject added.'];
}

/** POST category.edit — admin → Subjects → Edit. */
function echoo_action_category_edit(array $in, ?array $user): array
{
    $name = echoo_validate_category_name($in);
    $stmt = echoo_db()->prepare('UPDATE categories SET name = :n WHERE id = :id');
    $stmt->execute(['n' => $name, 'id' => echoo_field($in, 'id')]);
    if ($stmt->rowCount() === 0 && !in_array(echoo_field($in, 'id'), echoo_category_ids(), true)) {
        throw new EchooHttpException(404, 'That subject no longer exists.');
    }
    return ['message' => 'Subject updated.'];
}

/** POST category.delete — admin → Subjects → Remove. Books move to "Other subjects". */
function echoo_action_category_delete(array $in, ?array $user): array
{
    $id = echoo_field($in, 'id');
    if ($id === 'other') {
        throw new EchooHttpException(409, 'Keep Other subjects as a home for uncategorized books.');
    }
    echoo_transaction(function (PDO $db) use ($id): void {
        $db->prepare("UPDATE books SET category_id = 'other' WHERE category_id = :id")->execute(['id' => $id]);
        $db->prepare('DELETE FROM categories WHERE id = :id')->execute(['id' => $id]);
    });
    return ['message' => 'Subject removed.'];
}

/* ------------------------- admin.php helpers -------------------------- */

/**
 * Block or unblock a student (admin.php → Students). Uses the users.active
 * column: auth.php logs a blocked student out on their next request and
 * login refuses them; repository.php hides their books.
 * Their remember-me tokens are deleted so no cookie can log them back in.
 */
function echoo_admin_set_user_active(string $id, bool $active, array $admin): string
{
    if ($id === $admin['id']) {
        throw new EchooHttpException(409, 'You cannot block your own account.');
    }
    $target = echoo_find_user_by_id($id);
    if ($target === null) {
        throw new EchooHttpException(404, 'That account no longer exists.');
    }
    if ($target['role'] === 'admin') {
        throw new EchooHttpException(409, 'Admin accounts cannot be blocked here.');
    }
    $db = echoo_db();
    $db->prepare('UPDATE users SET active = :a WHERE id = :id')->execute(['a' => $active ? 1 : 0, 'id' => $id]);
    if (!$active) {
        $db->prepare('DELETE FROM remember_tokens WHERE user_id = :id')->execute(['id' => $id]);
    }
    return $active ? "{$target['name']} can use Echoo again." : "{$target['name']} is blocked. Their listings are hidden.";
}
