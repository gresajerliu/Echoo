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
 *        Java 1/3 helpers, Java 2/4 files (receipts), Java 5 PDO +
 *        procedures + transactions, Java 6 triggers fire on these
 *        INSERT/UPDATE/DELETEs (orders → books → audit_books), Java 7
 *        encryption + password hashing + preference cookies, Java 8
 *        sessions/ownership/SQL injection, Java 9 advanced filters,
 *        Java 10 exceptions (402 payment, try/finally), Java 12 status codes.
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

/** 404 unless the university is on the list; returns the row. */
function echoo_require_university(array $in): array
{
    $university = echoo_get_university(echoo_validate_university_id($in));
    if ($university === null) {
        throw new EchooHttpException(404, 'That university is no longer on the list.');
    }
    return $university;
}

/**
 * Runs $work inside a transaction: COMMIT if it finishes, ROLLBACK if it
 * throws (Java 5/6 — the QA scripts used ROLLBACK the same way).
 * Already inside one (tests/qa.php wraps everything in a transaction it
 * rolls back)? Then $work simply joins it.
 */
function echoo_transaction(callable $work): mixed
{
    $db = echoo_db();
    if ($db->inTransaction()) {
        return $work($db);
    }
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
    return ['message' => echoo_t('Welcome back, {name}.', ['name' => $first]), 'data' => ['role' => $row['role']]];
}

/** POST auth.register — main.js: register form. */
function echoo_action_register(array $in, ?array $user): array
{
    $data = echoo_validate_register($in);
    $data['university'] = echoo_canonical_university($data['university']);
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
            'bio' => echoo_t('New to Echoo and ready for another chapter.'),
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
    return ['message' => echoo_t($data['role'] === 'seller' ? 'Your seller account is ready.' : 'Your buyer account is ready.'), 'data' => ['role' => $data['role']]];
}

/** POST auth.logout — main.js: logout(). */
function echoo_action_logout(array $in, ?array $user): array
{
    echoo_logout();
    return ['message' => echoo_t('You are signed out.')];
}

/** POST profile.save — main.js: profile edit form (+ optional new photo). */
function echoo_action_profile_save(array $in, ?array $user): array
{
    $data = echoo_validate_profile($in);
    $data['university'] = echoo_canonical_university($data['university']);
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
    return ['message' => echoo_t('Your profile has been updated.')];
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
    return ['message' => echoo_t($role === 'seller' ? 'Your account is ready to list a book.' : 'Switched to your buyer experience.')];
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
        return ['message' => echoo_t('Removed from your favorites.'), 'data' => ['saved' => false]];
    }
    $db->prepare('INSERT INTO favorites (user_id, book_id) VALUES (:u, :b)')->execute(['u' => $user['id'], 'b' => $book['id']]);
    return ['message' => echoo_t('Saved to your favorites.'), 'data' => ['saved' => true]];
}

/** POST report.create — main.js "report-book". */
function echoo_action_report_create(array $in, ?array $user): array
{
    $data = echoo_validate_report($in);
    $book = echoo_require_book($data['bookId']);
    echoo_db()->prepare(
        'INSERT INTO reports (id, book_id, reporter_id, reason, created_on) VALUES (:id, :b, :u, :r, :d)'
    )->execute(['id' => echoo_new_id('r'), 'b' => $book['id'], 'u' => $user['id'], 'r' => $data['reason'], 'd' => echoo_today()]);
    return ['message' => echoo_t('Report sent for review.')];
}

/* ------------------------------- checkout ----------------------------- */

/** "ECH-7KQ2M9XA" — 8 random characters without look-alikes (0/O, 1/I). */
function echoo_new_order_reference(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = '';
    foreach (str_split(random_bytes(8)) as $byte) {
        $out .= $alphabet[ord($byte) % strlen($alphabet)];
    }
    return 'ECH-' . $out;
}

/**
 * The DEMO payment "provider". Only the published test cards are accepted
 * (see ECHOO_DEMO_CARDS); a declined test card throws
 * EchooPaymentException → HTTP 402 (Java 10). No money moves, ever.
 * Returns what may be stored: ['brand' => 'Visa', 'last4' => '4242'].
 */
function echoo_charge_demo_card(string $digits): array
{
    $result = ECHOO_DEMO_CARDS[$digits] ?? null;
    if ($result === null) {
        throw new EchooValidationException(['cardNumber' => 'This is a demo shop: please use one of the test cards shown on this page, never a real card.']);
    }
    if ($result === 'declined') {
        throw new EchooPaymentException('Your card was declined. Try the test card 4242 4242 4242 4242.', 'card_declined');
    }
    if ($result === 'insufficient_funds') {
        throw new EchooPaymentException('This card has insufficient funds. Try another test card.', 'insufficient_funds');
    }
    return ['brand' => echoo_card_brand($digits), 'last4' => substr($digits, -4)];
}

/**
 * POST order.create — main.js: the checkout form (#/checkout/<book id>).
 *   1. validate every field (Java 9 filter_var_array)
 *   2. in ONE transaction: lock the book row (SELECT … FOR UPDATE) so two
 *      students can't buy the same copy at the same moment, check it is
 *      still Available and not your own, "charge" the demo card, INSERT the
 *      order — trg_orders_ai then marks the book Sold/Reserved (Java 6)
 *   3. after COMMIT: write the text receipt (Java 4)
 * The full card number and CVC exist only inside this function: the
 * finally block wipes them, and only brand + last 4 digits are stored.
 */
function echoo_action_order_create(array $in, ?array $user): array
{
    $data = echoo_validate_checkout($in);
    try {
        $order = echoo_transaction(function (PDO $db) use ($data, $user): array {
            $stmt = $db->prepare('SELECT b.*, u.active AS seller_active FROM books b JOIN users u ON u.id = b.seller_id WHERE b.id = :id FOR UPDATE');
            $stmt->execute(['id' => $data['bookId']]);
            $book = $stmt->fetch();
            if ($book === false || (int)$book['seller_active'] !== 1) {
                throw new EchooHttpException(404, 'That listing no longer exists.');
            }
            if ($book['seller_id'] === $user['id']) {
                throw new EchooHttpException(409, 'This is your own listing — you cannot buy it.');
            }
            if ($book['status'] !== 'Available') {
                throw new EchooHttpException(409, 'Someone else just reserved this book. Have a look at similar ones.');
            }

            $card = ['brand' => null, 'last4' => null];
            if ($data['method'] === 'card') {
                $card = echoo_charge_demo_card((string)$data['cardNumber']);
            }
            $fee = $data['fulfillment'] === 'delivery' ? ECHOO_DELIVERY_FEE : 0.0;
            $price = round((float)$book['price'], 2);
            $contact = [
                'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'],
                'address' => $data['address'], 'city' => $data['city'], 'postcode' => $data['postcode'],
                'note' => $data['note'],
            ];
            $row = [
                'id' => echoo_new_id('o'), 'reference' => echoo_new_order_reference(),
                'book' => $book['id'], 'buyer' => $user['id'], 'seller' => $book['seller_id'],
                'title' => $book['title'], 'price' => $price, 'fee' => $fee, 'total' => round($price + $fee, 2),
                'method' => $data['method'], 'brand' => $card['brand'], 'last4' => $card['last4'],
                'fulfillment' => $data['fulfillment'], 'pickup' => $data['pickupPoint'],
                // Java 7: the address and phone number are encrypted before INSERT.
                'contact' => echoo_encrypt(json_encode($contact, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
                'status' => $data['method'] === 'card' ? 'Paid' : 'Pending',
                'at' => echoo_now_utc(),
            ];
            $db->prepare(
                'INSERT INTO orders (id, reference, book_id, buyer_id, seller_id, book_title, book_price, shipping_fee,
                    total, payment_method, card_brand, card_last4, fulfillment, pickup_point, contact_encrypted, status, created_at)
                 VALUES (:id, :reference, :book, :buyer, :seller, :title, :price, :fee,
                    :total, :method, :brand, :last4, :fulfillment, :pickup, :contact, :status, :at)'
            )->execute($row);
            return echoo_order_to_json(echoo_get_order($row['id']) + ['my_role' => 'buyer']);
        });
    } finally {
        // Java 10 finally: runs on success AND after every exception above.
        $data['cardNumber'] = $data['cvc'] = null;
        unset($data);
    }

    // The receipt is written after COMMIT. If that fails the order still
    // exists, and api/receipt.php writes the file on the first download.
    try {
        $seller = echoo_find_user_by_id((string)$order['sellerId']);
        echoo_write_receipt($order, (string)($seller['name'] ?? 'Echoo student'));
    } catch (Throwable $e) {
        echoo_log_error($e, 'receipt-write');
    }

    $message = $order['status'] === 'Paid'
        ? echoo_t('Payment received — order {ref} is confirmed.', ['ref' => $order['reference']])
        : echoo_t('Order {ref} is reserved. Pay the seller in cash at pickup.', ['ref' => $order['reference']]);
    return ['message' => $message, 'data' => ['order' => $order]];
}

/**
 * POST order.status — main.js: "My orders" page.
 *   seller → Completed (book handed over) or Cancelled
 *   buyer  → Cancelled, but only while a cash order is still Pending
 * trg_orders_au moves the book to Sold / back to Available (Java 6).
 */
function echoo_action_order_status(array $in, ?array $user): array
{
    $data = echoo_validate_order_status($in);
    $order = echoo_get_order($data['id']);
    if ($order === null || ($order['buyer_id'] !== $user['id'] && $order['seller_id'] !== $user['id'])) {
        throw new EchooHttpException(404, 'That order no longer exists.');
    }
    if (in_array($order['status'], ['Completed', 'Cancelled'], true)) {
        throw new EchooHttpException(409, 'This order is already closed.');
    }
    $isSeller = $order['seller_id'] === $user['id'];
    if (!$isSeller && !($data['status'] === 'Cancelled' && $order['status'] === 'Pending')) {
        throw new EchooHttpException(403, 'Only the seller can complete this order.');
    }
    echoo_db()->prepare('UPDATE orders SET status = :s WHERE id = :id')->execute(['s' => $data['status'], 'id' => $order['id']]);
    return ['message' => $data['status'] === 'Completed'
        ? echoo_t('Order {ref} completed. Enjoy the next chapter!', ['ref' => $order['reference']])
        : echoo_t('Order {ref} cancelled. The book is back on the shelf.', ['ref' => $order['reference']])];
}

/* ----------------------------- preferences ---------------------------- */

/**
 * POST prefs.save — main.js: the EN/SQ switch, the sun/moon button and the
 * cookie banner. Works for visitors too.
 * The banner's answer is stored first (Java 7 cookie), because it decides
 * where the language and theme are kept: in one-year cookies ('all') or
 * only in the session ('essential' / not answered yet).
 * When the language changes, the Albanian dictionary is sent along so the
 * page can switch instantly without a reload.
 */
function echoo_action_prefs_save(array $in, ?array $user): array
{
    $prefs = echoo_validate_prefs($in);
    if ($prefs['cookies'] !== null) {
        echoo_save_cookie_consent($prefs['cookies']);
    }
    echoo_save_preferences($prefs['lang'], $prefs['theme']);
    $result = ['data' => ['lang' => echoo_lang(), 'theme' => echoo_theme(), 'cookies' => echoo_cookie_consent()]];
    if ($prefs['lang'] !== null) {
        $result['data']['dictionary'] = (object)echoo_translations(echoo_lang());
        $result['message'] = echoo_t('Language switched to English.');
    } elseif ($prefs['cookies'] !== null) {
        $result['message'] = $prefs['cookies'] === 'all'
            ? echoo_t('Cookies accepted. Enjoy!')
            : echoo_t('Only essential cookies. Your language and theme are kept until you close the browser.');
    }
    return $result;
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
    // Spelled the way the admin's list spells it; a name that is not on the
    // list yet is added for review by trg_books_ai/au_university (Java 6).
    $data['university'] = echoo_canonical_university($data['university']);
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
    return ['message' => echoo_t($old ? 'Your listing has been updated.' : 'Your book is on the shelf.'), 'data' => ['id' => $bookId]];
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
    return ['message' => echoo_t('Listing marked {status}.', ['status' => mb_strtolower(echoo_t($status))])];
}

/** POST book.delete — main.js "delete-book" (seller's own listing). */
function echoo_action_book_delete(array $in, ?array $user): array
{
    $book = echoo_require_book(echoo_field($in, 'id'));
    echoo_require_owner($book, $user);
    echoo_transaction(fn(PDO $db) => echoo_delete_book_with_files($db, $book['id']));
    return ['message' => echoo_t('Listing deleted.')];
}

/* --------------------------------- admin ------------------------------ */

/** POST report.resolve — admin → Reports. */
function echoo_action_report_resolve(array $in, ?array $user): array
{
    echoo_db()->prepare('UPDATE reports SET resolved = 1 WHERE id = :id')->execute(['id' => echoo_field($in, 'id')]);
    return ['message' => echoo_t('Report resolved.')];
}

/** POST admin.book.delete — admin removes any listing. */
function echoo_action_admin_book_delete(array $in, ?array $user): array
{
    $book = echoo_require_book(echoo_field($in, 'id'));
    echoo_transaction(fn(PDO $db) => echoo_delete_book_with_files($db, $book['id']));
    return ['message' => echoo_t('Listing removed from the marketplace.')];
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
    return ['message' => echoo_t($total === 1 ? 'Student account removed with {n} listing.' : 'Student account removed with {n} listings.', ['n' => $total])];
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
    return ['message' => echoo_t('Subject added.')];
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
    return ['message' => echoo_t('Subject updated.')];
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
    return ['message' => echoo_t('Subject removed.')];
}

/**
 * POST university.add — admin → Universities → Add.
 * A name a seller already typed (still "new") is simply marked as checked.
 */
function echoo_action_university_add(array $in, ?array $user): array
{
    $name = echoo_validate_university_name($in);
    $db = echoo_db();
    $stmt = $db->prepare('SELECT id, reviewed FROM universities WHERE name = :n LIMIT 1');
    $stmt->execute(['n' => $name]);
    $existing = $stmt->fetch();
    if ($existing !== false && (int)$existing['reviewed'] === 1) {
        throw new EchooHttpException(409, 'That university is already on the list.');
    }
    if ($existing !== false) {
        $db->prepare('UPDATE universities SET reviewed = 1 WHERE id = :id')->execute(['id' => $existing['id']]);
    } else {
        $db->prepare('INSERT INTO universities (name, reviewed, added_by) VALUES (:n, 1, :u)')
           ->execute(['n' => $name, 'u' => $user['id']]);
    }
    return ['message' => echoo_t('University added.')];
}

/** POST university.approve — admin → Universities → Keep (a name a seller typed). */
function echoo_action_university_approve(array $in, ?array $user): array
{
    $university = echoo_require_university($in);
    echoo_db()->prepare('UPDATE universities SET reviewed = 1 WHERE id = :id')->execute(['id' => $university['id']]);
    return ['message' => echoo_t('{name} is on the list now.', ['name' => $university['name']])];
}

/**
 * POST university.rename — admin → Universities → Rename or merge.
 * Every book and student profile that uses the old name gets the new one.
 * If the new name is ALREADY on the list, the two are merged: everything
 * moves to the existing university and the duplicate disappears. All in
 * one transaction, so a failure changes nothing (Java 5/6).
 */
function echoo_action_university_rename(array $in, ?array $user): array
{
    $university = echoo_require_university($in);
    $name = echoo_validate_university_name($in);
    return echoo_transaction(function (PDO $db) use ($university, $name): array {
        $stmt = $db->prepare('SELECT id, name FROM universities WHERE name = :n LIMIT 1');
        $stmt->execute(['n' => $name]);
        $target = $stmt->fetch();
        $merge = $target !== false && (int)$target['id'] !== (int)$university['id'];
        if ($merge) {
            $name = (string)$target['name'];   // keep the spelling already on the list
            $db->prepare('DELETE FROM universities WHERE id = :id')->execute(['id' => $university['id']]);
            $db->prepare('UPDATE universities SET reviewed = 1 WHERE id = :id')->execute(['id' => $target['id']]);
        } else {
            $db->prepare('UPDATE universities SET name = :n, reviewed = 1 WHERE id = :id')
               ->execute(['n' => $name, 'id' => $university['id']]);
        }
        // The list already holds the new name, so trg_books_au_university adds
        // nothing here; trg_books_au writes each moved book to the history.
        $books = $db->prepare('UPDATE books SET university = :new WHERE university = :old');
        $books->execute(['new' => $name, 'old' => $university['name']]);
        $db->prepare('UPDATE users SET university = :new WHERE university = :old')
           ->execute(['new' => $name, 'old' => $university['name']]);
        $moved = $books->rowCount();
        if (!$merge) {
            return ['message' => echoo_t('Renamed to {name}.', ['name' => $name])];
        }
        return ['message' => echoo_t($moved === 1 ? 'Merged into {name}. {n} book moved.' : 'Merged into {name}. {n} books moved.', ['name' => $name, 'n' => $moved])];
    });
}

/** POST university.delete — admin → Universities → Remove (only when no book uses it). */
function echoo_action_university_delete(array $in, ?array $user): array
{
    $university = echoo_require_university($in);
    $db = echoo_db();
    $stmt = $db->prepare('SELECT COUNT(*) FROM books WHERE university = :n');
    $stmt->execute(['n' => $university['name']]);
    if ((int)$stmt->fetchColumn() > 0) {
        throw new EchooHttpException(409, 'Books are still listed under this university. Rename it or merge it into another one instead.');
    }
    $db->prepare('DELETE FROM universities WHERE id = :id')->execute(['id' => $university['id']]);
    return ['message' => echoo_t('University removed.')];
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
    return echoo_t($active ? '{name} can use Echoo again.' : '{name} is blocked. Their listings are hidden.', ['name' => $target['name']]);
}
