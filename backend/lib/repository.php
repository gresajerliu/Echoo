<?php
/**
 * =====================================================================
 * ECHOO · backend/lib/repository.php — reading data out of MySQL
 * ---------------------------------------------------------------------
 * WHAT:  Builds the "state" object the frontend draws its pages from:
 *          { currentUserId, users, books, categories, universities,
 *            orders, favorites, viewed, reported, notices, menu, lang,
 *            theme, csrf, allowedActions }
 *        plus a few smaller reads (one book, subject IDs, the university
 *        list and its spelling, audit history, statistics).
 * WHY:   assets/js/views.js was written to read exactly this shape from
 *        localStorage. By returning the SAME shape from the server, none of
 *        the page templates had to change — only where the data comes from.
 *        Each user only receives what they are allowed to see:
 *          * orders   → only their own purchases and sales (contact details
 *                       decrypted only for the buyer and the seller)
 *          * emails   → only their own, or everyone's for the admin
 *          * reports  → admin only
 * COURSE: Java 3 (building nested arrays: list → map by key, array_map,
 *        array_column), Java 5 (SELECT with PDO prepared statements,
 *        CALL sp_category_counts / sp_marketplace_stats / sp_user_orders,
 *        sp_seller_revenue with OUT parameters),
 *        Java 6 (reading the audit_books history the triggers write),
 *        Java 7 (echoo_decrypt for order contact details), Java 2 (notices),
 *        Java 11 (state.menu built by echoo_site_menu for the user's role).
 * CONNECTS TO: api/index.php sends echoo_build_state() after every action;
 *        assets/js/store.js puts it into the page; actions.php uses
 *        echoo_get_book() and echoo_category_ids().
 * =====================================================================
 */
declare(strict_types=1);

/** Turns a books table row (+ its photo names) into the frontend's book object. */
function echoo_book_to_json(array $row, array $imageNames): array
{
    $images = array_map('echoo_image_url', $imageNames);
    $book = [
        'id'            => $row['id'],
        'title'         => $row['title'],
        'author'        => $row['author'],
        'isbn'          => $row['isbn'],
        'category'      => $row['category_id'],
        'description'   => $row['description'],
        'price'         => (float)$row['price'],          // DECIMAL arrives as a string
        'originalPrice' => (float)$row['original_price'],
        'condition'     => $row['book_condition'],
        'status'        => $row['status'],
        'sellerId'      => $row['seller_id'],
        'university'    => $row['university'],
        'faculty'       => $row['faculty'],
        'program'       => $row['program'],
        'course'        => $row['course'],
        'date'          => $row['listed_on'],
        'cover'         => $row['cover'],
        'featured'      => (bool)$row['featured'],
        'image'         => $images[0] ?? '',
        'images'        => $images,
    ];
    if ($row['level'] !== null && $row['level'] !== '') {
        $book['level'] = $row['level'];
    }
    return $book;
}

/** Turns a users row into the frontend's user object (email only if allowed). */
function echoo_user_to_json(array $row, bool $withEmail): array
{
    $user = [
        'id'         => $row['id'],
        'name'       => $row['name'],
        'role'       => echoo_role($row['role']),
        'university' => $row['university'],
        'faculty'    => $row['faculty'],
        'program'    => $row['program'],
        'joined'     => $row['joined'],
        'bio'        => $row['bio'],
        'initials'   => $row['initials'],
        'color'      => $row['color'],
    ];
    if ($withEmail) {
        $user['email'] = $row['email'];
    }
    if (!empty($row['avatar_file'])) {
        $user['avatarImage'] = echoo_image_url((string)$row['avatar_file']);
    }
    return $user;
}

/** photo names grouped by book: ['b-001' => ['a.jpg','b.jpg'], ...] — Java 3 */
function echoo_images_by_book(?string $bookId = null): array
{
    $sql = 'SELECT book_id, file_name FROM book_images';
    $params = [];
    if ($bookId !== null) {
        $sql .= ' WHERE book_id = :id';
        $params['id'] = $bookId;
    }
    $stmt = echoo_db()->prepare($sql . ' ORDER BY book_id, position, id');
    $stmt->execute($params);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[$row['book_id']][] = $row['file_name'];
    }
    return $map;
}

/**
 * Turns an orders row into the frontend's order object. The buyer's
 * contact details are decrypted here (Java 7) — this function is only ever
 * called for orders the current user bought or sold (sp_user_orders), or
 * by order.create for the buyer who just placed it.
 */
function echoo_order_to_json(array $row): array
{
    try {
        $contact = json_decode(echoo_decrypt((string)$row['contact_encrypted']), true, 4, JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        echoo_log_error($e, 'order-decrypt');   // tampered row or wrong key
        $contact = [];
    }
    return [
        'id'          => $row['id'],
        'reference'   => $row['reference'],
        'bookId'      => $row['book_id'],
        'buyerId'     => $row['buyer_id'],
        'sellerId'    => $row['seller_id'],
        'title'       => $row['book_title'],
        'price'       => (float)$row['book_price'],
        'shipping'    => (float)$row['shipping_fee'],
        'total'       => (float)$row['total'],
        'method'      => $row['payment_method'],
        'cardBrand'   => $row['card_brand'],
        'cardLast4'   => $row['card_last4'],
        'fulfillment' => $row['fulfillment'],
        'pickupPoint' => $row['pickup_point'],
        'status'      => $row['status'],
        'createdAt'   => echoo_iso_time((string)$row['created_at']),
        'role'        => $row['my_role'] ?? null,
        'contact'     => is_array($contact) ? $contact : [],
    ];
}

/** One order row by id (or null). */
function echoo_get_order(string $id): ?array
{
    $stmt = echoo_db()->prepare('SELECT * FROM orders WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/** One order row by its public reference "ECH-XXXXXXXX" (or null). */
function echoo_get_order_by_reference(string $reference): ?array
{
    $stmt = echoo_db()->prepare('SELECT * FROM orders WHERE reference = :r LIMIT 1');
    $stmt->execute(['r' => $reference]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/** One book as a raw DB row (or null). Used to check ownership before edits. */
function echoo_get_book(string $id): ?array
{
    $stmt = echoo_db()->prepare('SELECT * FROM books WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/** All subject IDs — the whitelist for the book form's category field. */
function echoo_category_ids(): array
{
    return echoo_db()->query('SELECT id FROM categories')->fetchAll(PDO::FETCH_COLUMN);
}

/** The universities the admin has checked — suggestions in every "University" field. */
function echoo_university_names(): array
{
    return echoo_db()->query('SELECT name FROM universities WHERE reviewed = 1 ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * A typed university, written the way the list writes it:
 * "university of tirana" → "University of Tirana". A name that is not on
 * the list yet is returned as typed (trg_books_ai_university adds it).
 */
function echoo_canonical_university(string $name): string
{
    $name = echoo_clean_university($name);
    if ($name === '') {
        return '';
    }
    $stmt = echoo_db()->prepare('SELECT name FROM universities WHERE name = :n LIMIT 1');
    $stmt->execute(['n' => $name]);
    $found = $stmt->fetchColumn();
    return $found === false ? $name : (string)$found;
}

/** One row of the universities list by id (or null). */
function echoo_get_university(int $id): ?array
{
    $stmt = echoo_db()->prepare('SELECT * FROM universities WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/**
 * THE state object. $user is the logged-in row from auth.php, or null.
 */
function echoo_build_state(?array $user): array
{
    $db = echoo_db();
    $userId = $user['id'] ?? null;
    $role = $user['role'] ?? null;
    $isAdmin = $role === 'admin';

    // Subjects + live book counts from the stored procedure (Java 5).
    $counts = array_column(echoo_call('sp_category_counts'), 'total', 'id');
    $categories = array_map(static fn(array $c): array => [
        'id' => $c['id'], 'name' => $c['name'], 'icon' => $c['icon'], 'count' => (int)($counts[$c['id']] ?? 0),
    ], $db->query('SELECT id, name, icon FROM categories ORDER BY sort_order, name')->fetchAll());

    // Users: public profile for everyone; emails only for yourself / admin.
    $users = array_map(
        static fn(array $row): array => echoo_user_to_json($row, $isAdmin || $row['id'] === $userId),
        $db->query('SELECT * FROM users WHERE active = 1 ORDER BY joined, name')->fetchAll()
    );

    // Books, newest first, with their photos.
    $images = echoo_images_by_book();
    $books = array_map(
        static fn(array $row): array => echoo_book_to_json($row, $images[$row['id']] ?? []),
        // Books of blocked students (users.active = 0) are hidden from the marketplace.
        $db->query('SELECT b.* FROM books b JOIN users u ON u.id = b.seller_id AND u.active = 1
                    ORDER BY b.listed_on DESC, b.created_at DESC')->fetchAll()
    );

    $favorites = [];
    $viewed = [];
    $orders = [];
    $sales = null;
    if ($userId !== null) {
        $stmt = $db->prepare('SELECT book_id FROM favorites WHERE user_id = :u ORDER BY created_at DESC');
        $stmt->execute(['u' => $userId]);
        $favorites[$userId] = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $stmt = $db->prepare('SELECT book_id FROM book_views WHERE user_id = :u ORDER BY viewed_at DESC LIMIT 8');
        $stmt->execute(['u' => $userId]);
        $viewed[$userId] = $stmt->fetchAll(PDO::FETCH_COLUMN);

        // Purchases and sales of this user only (stored procedure, Java 5).
        $orders = array_map('echoo_order_to_json', echoo_call('sp_user_orders', [$userId]));

        if (!$isAdmin) {
            // Two OUT parameters (Java 5): how many books sold, and for how much.
            $db->prepare('CALL sp_seller_revenue(:id, @sales, @revenue)')->execute(['id' => $userId]);
            $row = $db->query('SELECT @sales AS sales, @revenue AS revenue')->fetch();
            $sales = ['count' => (int)$row['sales'], 'revenue' => (float)$row['revenue']];
        }
    }

    $reported = [];
    if ($isAdmin) {
        $reported = array_map(static fn(array $r): array => [
            'id' => $r['id'], 'bookId' => $r['book_id'], 'reason' => $r['reason'], 'date' => $r['created_on'],
        ], $db->query('SELECT * FROM reports WHERE resolved = 0 ORDER BY created_on DESC')->fetchAll());
    }

    $routes = require ECHOO_BACKEND . '/routes.php';

    $state = [
        'backend'        => true,
        'currentUserId'  => $userId,
        'users'          => $users,
        'books'          => $books,
        'categories'     => $categories,
        'universities'   => echoo_university_names(),           // suggestions for the forms
        'orders'         => $orders,
        'favorites'      => $favorites,
        'viewed'         => $viewed,
        'reported'       => $reported,
        'notices'        => echoo_read_notices(),               // Java 2
        'menu'           => echoo_site_menu($role),             // Java 11
        'allowedActions' => echoo_actions_for_role($routes, $role), // Java 11
        'lang'           => echoo_lang(),                       // Java 7 cookie
        'theme'          => echoo_theme(),                      // Java 7 cookie
        'cookies'        => echoo_cookie_consent(),             // Java 7: null → show the cookie banner
        'checkout'       => [
            'deliveryFee'  => ECHOO_DELIVERY_FEE,
            'pickupPoints' => array_map(static fn(string $label): string => echoo_t($label), ECHOO_PICKUP_POINTS),
        ],
        'today'          => echoo_format_day_label(new DateTimeImmutable('today')),
        'csrf'           => echoo_csrf_token(),                 // Java 8
    ];
    if ($sales !== null) {
        $state['sales'] = $sales;
    }
    if ($isAdmin) {
        $state['adminOverview'] = echoo_admin_overview($categories); // real dashboard numbers
    }
    return $state;
}

/** Latest listing changes written by the triggers in 03-triggers-audit.sql (Java 6). */
function echoo_audit_history(int $limit = 100): array
{
    $stmt = echoo_db()->prepare(
        'SELECT book_id, action, title_before, title_after, price_before, price_after,
                status_before, status_after, seller_id, changed_at
         FROM audit_books ORDER BY id DESC LIMIT :n'
    );
    $stmt->bindValue('n', max(1, min($limit, 500)), PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/** Counters from sp_marketplace_stats (Java 5). Revenue is money, the rest are counts. */
function echoo_marketplace_stats(): array
{
    $row = echoo_call('sp_marketplace_stats')[0] ?? [];
    $stats = [];
    foreach ($row as $key => $value) {
        $stats[$key] = $key === 'revenue_total' ? round((float)$value, 2) : (int)$value;
    }
    return $stats;
}

/* =====================================================================
 * SEARCH — the Explore page (moved here from views.js)
 * ===================================================================== */

/**
 * Escapes % _ and \ so a student searching for "100%" looks for the
 * characters "100%", not "100 followed by anything". — Java 8 safe search
 */
function echoo_like(string $text): string
{
    return '%' . addcslashes($text, '%_\\') . '%';
}

/**
 * Runs the Explore search in MySQL and returns
 *   ['books' => [...book objects...], 'universities' => [...], 'programs' => [...], 'total' => n]
 * $f must come from echoo_validate_search().
 * Every value is a bound parameter; the only SQL built from text is
 * ORDER BY, and that comes from a fixed whitelist (columns cannot be bound).
 */
function echoo_search_books(array $f): array
{
    $where = ["b.status <> 'Sold'"];   // sold books are not for sale any more
    $params = [];

    if ($f['q'] !== '') {
        // Same fields the old JavaScript searched. With real prepared
        // statements every placeholder needs its own name (:q0, :q1 …).
        $columns = ['b.title', 'b.author', 'b.isbn', 'b.description', 'b.university', 'b.program', 'b.course'];
        $like = [];
        foreach ($columns as $i => $column) {
            $like[] = "{$column} LIKE :q{$i}";
            $params["q{$i}"] = echoo_like($f['q']);
        }
        $where[] = '(' . implode(' OR ', $like) . ')';
    }
    foreach (['category' => 'b.category_id', 'condition' => 'b.book_condition', 'level' => 'b.level', 'program' => 'b.program'] as $key => $column) {
        if ($f[$key] !== '') {
            $where[] = "{$column} = :{$key}";
            $params[$key] = $f[$key];
        }
    }
    if ($f['university'] === '1') {
        // "Universities only" link from the home page: skip schools.
        $where[] = "b.university <> '' AND LOWER(b.university) NOT LIKE '%school%'";
    } elseif ($f['university'] !== '') {
        $where[] = 'b.university = :university';
        $params['university'] = $f['university'];
    }
    if ($f['min'] !== null) { $where[] = 'b.price >= :min'; $params['min'] = $f['min']; }
    if ($f['max'] !== null) { $where[] = 'b.price <= :max'; $params['max'] = $f['max']; }

    $orderBy = [
        'recent'     => 'b.listed_on DESC, b.created_at DESC',
        'price_asc'  => 'b.price ASC, b.title ASC',
        'price_desc' => 'b.price DESC, b.title ASC',
        'title'      => 'b.title ASC',
    ][$f['sort']] ?? 'b.listed_on DESC';

    // JOIN users: books of blocked students are not shown.
    $stmt = echoo_db()->prepare('SELECT b.* FROM books b JOIN users u ON u.id = b.seller_id AND u.active = 1 WHERE '
        . implode(' AND ', $where) . ' ORDER BY ' . $orderBy);
    $stmt->execute($params);
    $images = echoo_images_by_book();
    $books = array_map(
        static fn(array $row): array => echoo_book_to_json($row, $images[$row['id']] ?? []),
        $stmt->fetchAll()
    );

    // Choices for the University / Program dropdowns (from ALL books).
    $db = echoo_db();
    return [
        'books'        => $books,
        'total'        => count($books),
        'universities' => $db->query("SELECT DISTINCT university FROM books WHERE university <> '' ORDER BY university")->fetchAll(PDO::FETCH_COLUMN),
        'programs'     => $db->query("SELECT DISTINCT program FROM books WHERE program <> '' ORDER BY program")->fetchAll(PDO::FETCH_COLUMN),
    ];
}

/* =====================================================================
 * ADMIN DASHBOARD numbers (moved here from fake values in views.js)
 * ===================================================================== */

/**
 * Real figures for the admin overview:
 *   stats    → sp_marketplace_stats (Java 5)
 *   activity → last 7 days of new listings / books sold, read from the
 *              audit_books table the triggers fill (Java 6), grouped by
 *              LOCAL day in PHP (Java 3: DateTimeImmutable, time zones)
 *   popular  → top 5 subjects by share of books for sale
 *   dateLabel→ today, e.g. "SATURDAY, DECEMBER 19" / "E SHTUNË, 19 DHJETOR"
 */
function echoo_admin_overview(array $categories): array
{
    $zone = new DateTimeZone(date_default_timezone_get());
    $today = new DateTimeImmutable('today', $zone);

    // 7 empty days, oldest first: ['2026-12-13' => ['day' => 'SUN', ...], ...]
    $days = [];
    for ($i = 6; $i >= 0; $i--) {
        $date = $today->modify("-{$i} days");
        $days[$date->format('Y-m-d')] = ['day' => (ECHOO_CALENDAR[echoo_lang()] ?? ECHOO_CALENDAR['en'])['dshort'][(int)$date->format('w')], 'date' => $date->format('Y-m-d'), 'listed' => 0, 'sold' => 0];
    }

    $since = $today->modify('-7 days')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $stmt = echoo_db()->prepare(
        "SELECT action, status_before, status_after, changed_at FROM audit_books
         WHERE changed_at >= :since AND (action = 'INSERT'
           OR (action = 'UPDATE' AND status_after = 'Sold' AND status_before <> 'Sold'))"
    );
    $stmt->execute(['since' => $since]);
    foreach ($stmt->fetchAll() as $row) {
        // changed_at is UTC (see db.php) → convert to the local day.
        $local = (new DateTimeImmutable((string)$row['changed_at'], new DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d');
        if (isset($days[$local])) {
            $days[$local][$row['action'] === 'INSERT' ? 'listed' : 'sold']++;
        }
    }
    // Bar heights in % of the busiest day (at least 4% so a 0 is still visible).
    // array_values: spreading string keys would pass named arguments to max().
    $max = max(1, ...array_values(array_map(static fn(array $d): int => max($d['listed'], $d['sold']), $days)));
    $activity = array_map(static fn(array $d): array => $d + [
        'listedPct' => max(4, (int)round($d['listed'] / $max * 100)),
        'soldPct'   => max(4, (int)round($d['sold'] / $max * 100)),
    ], array_values($days));

    // Popular subjects: share of all books currently for sale.
    $forSale = array_sum(array_column($categories, 'count'));
    usort($categories, static fn(array $a, array $b): int => $b['count'] <=> $a['count']);
    $popular = array_map(static fn(array $c): array => [
        'name' => $c['name'], 'count' => $c['count'],
        'percent' => $forSale > 0 ? (int)round($c['count'] / $forSale * 100) : 0,
    ], array_slice($categories, 0, 5));

    return [
        'dateLabel' => mb_strtoupper(echoo_format_day_label($today)),
        'stats'     => echoo_marketplace_stats(),
        'activity'  => $activity,
        'popular'   => $popular,
    ];
}
