<?php
/**
 * =====================================================================
 * ECHOO · backend/tests/qa.php — automatic checks you run from the CLI
 * ---------------------------------------------------------------------
 * WHAT:  Runs ~90 small tests and prints PASS/FAIL for each:
 *          A. pure functions (no DB): validation (incl. checkout with
 *             filter_var_array), helpers, translations, menu rules,
 *             status classes, release checklist, SQL file splitting
 *          B. encryption: round-trip + one flipped bit must be rejected;
 *             receipts: written with fwrite, read back with fgets
 *          C. database (if installed): procedures, triggers, constraints —
 *             inside a TRANSACTION that is ROLLED BACK at the end, so the
 *             real data is never changed.
 *        Exit code 0 = all passed, 1 = something failed.
 * WHY:   Clicking through the site after every change is slow and easy to
 *        forget. A script that checks the important rules in a second
 *        catches mistakes before your users do.
 * COURSE: Java 12 (testing a web application: qa-java*.php scripts,
 *        functional tests, awd12_permbledhje summary), Java 6 (qa-java6:
 *        test triggers with ROLLBACK), Java 7 (tamper test), Java 9
 *        (validation tests without a database), Java 11 (menu filter).
 * HOW TO RUN:
 *        C:\xampp\php\php.exe C:\Users\Public.ASUS\Echoo\backend\tests\qa.php
 * CONNECTS TO: everything in backend/lib, routes.php, sql/*.sql.
 *        Not reachable from the browser (backend/.htaccess + CLI check).
 * =====================================================================
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require dirname(__DIR__) . '/install.php'; // bootstrap + echoo_sql_statements()

$results = [];
/** Records one test result. */
function t(string $name, bool $ok): void
{
    global $results;
    $results[$name] = $ok;
    echo ($ok ? "  PASS  " : "  FAIL  "), $name, PHP_EOL;
}
/** True if $fn throws EchooValidationException with $field in its errors. */
function rejects(callable $fn, string $field): bool
{
    try {
        $fn();
        return false;
    } catch (EchooValidationException $e) {
        return array_key_exists($field, $e->errors());
    }
}

echo PHP_EOL, "A. Validation, helpers, menu (no database)", PHP_EOL;

$goodBook = ['title' => 'Clean Code', 'author' => 'Robert C. Martin', 'isbn' => '978-0132350884',
    'category' => 'computer-science', 'description' => 'Good copy.', 'price' => '22', 'originalPrice' => '49',
    'condition' => 'Good', 'university' => 'UKZ', 'faculty' => 'CS', 'program' => 'CS', 'course' => '', 'images' => []];
$cats = ['computer-science', 'other'];
$clean = echoo_validate_book($goodBook, $cats);
t('valid book passes and ISBN loses hyphens', $clean['isbn'] === '9780132350884');
t('empty course becomes "General studies"', $clean['course'] === 'General studies');
t('price is a float', $clean['price'] === 22.0);
t('negative price rejected', rejects(fn() => echoo_validate_book(['price' => '-1'] + $goodBook, $cats), 'price'));
t('price as text rejected', rejects(fn() => echoo_validate_book(['price' => '12abc'] + $goodBook, $cats), 'price'));
t('bad ISBN rejected', rejects(fn() => echoo_validate_book(['isbn' => '12345'] + $goodBook, $cats), 'isbn'));
t('unknown subject rejected (whitelist)', rejects(fn() => echoo_validate_book(['category' => 'hacking'] + $goodBook, $cats), 'category'));
t('unknown condition rejected', rejects(fn() => echoo_validate_book(['condition' => 'Mint'] + $goodBook, $cats), 'condition'));
t('5 photos rejected', rejects(fn() => echoo_validate_book(['images' => ['a', 'b', 'c', 'd', 'e']] + $goodBook, $cats), 'image'));
t('array instead of title rejected', rejects(fn() => echoo_validate_book(['title' => ['x']] + $goodBook, $cats), 'title'));

$reg = ['name' => 'Leona Berisha', 'email' => ' Leona@Example.com ', 'password' => 'secret12', 'confirm' => 'secret12', 'role' => 'admin'];
$r = echoo_validate_register($reg);
t('register: email trimmed + lowercased', $r['email'] === 'leona@example.com');
t('register: a role sent by the browser is ignored', !array_key_exists('role', $r));
t('register: Albanian letters allowed in names', echoo_valid_person_name('Arbër Çollaku'));
t('register: digits in name rejected', rejects(fn() => echoo_validate_register(['name' => 'R2D2'] + $reg), 'name'));
t('register: short password rejected', rejects(fn() => echoo_validate_register(['password' => '123', 'confirm' => '123'] + $reg), 'password'));
t('register: mismatched confirm rejected', rejects(fn() => echoo_validate_register(['confirm' => 'other'] + $reg), 'confirm'));
t('register: bad email rejected', rejects(fn() => echoo_validate_register(['email' => 'not-an-email'] + $reg), 'email'));
t('university: extra spaces are tidied in the book form', echoo_validate_book(['university' => '  University   of  Prishtina '] + $goodBook, $cats)['university'] === 'University of Prishtina');
t('university name (admin): tidied, 2–150 characters with a letter', echoo_validate_university_name(['name' => ' Universiteti  i Prishtinës ']) === 'Universiteti i Prishtinës'
    && rejects(fn() => echoo_validate_university_name(['name' => '!!']), 'name'));
t('university id must be a whole number (404 otherwise)', (function () { try { echoo_validate_university_id(['id' => '1 OR 1=1']); } catch (EchooHttpException $e) { return $e->status() === 404; } return false; })());

// Checkout — Java 9 advanced filters (filter_var_array + FILTER_CALLBACK).
$nextYear = (string)((int)date('Y') + 1);
$checkout = ['bookId' => 'b-001', 'name' => 'Leon Hoxha', 'email' => ' Leon@Student.Echoo ', 'phone' => '+383 44 123 456',
    'fulfillment' => 'pickup', 'pickupPoint' => 'library', 'method' => 'card', 'cardName' => 'Leon Hoxha',
    'cardNumber' => '4242 4242 4242 4242', 'expMonth' => '07', 'expYear' => substr($nextYear, 2), 'cvc' => '123'];
$co = echoo_validate_checkout($checkout);
t('checkout: valid card order passes, email trimmed + lowercased', $co['email'] === 'leon@student.echoo' && $co['method'] === 'card');
t('checkout: card number loses spaces ("07"/"YY" expiry accepted)', $co['cardNumber'] === '4242424242424242');
t('checkout: Luhn check rejects a mistyped card', rejects(fn() => echoo_validate_checkout(['cardNumber' => '4242 4242 4242 4241'] + $checkout), 'cardNumber'));
$lastMonth = (int)date('n') > 1 ? (string)((int)date('n') - 1) : null;   // in January there is no earlier month this year
t('checkout: expired card rejected', $lastMonth === null || rejects(fn() => echoo_validate_checkout(['expMonth' => $lastMonth, 'expYear' => date('Y')] + $checkout), 'expMonth'));
t('checkout: month 13 rejected (FILTER_VALIDATE_INT range)', rejects(fn() => echoo_validate_checkout(['expMonth' => '13'] + $checkout), 'expMonth'));
t('checkout: 2-digit CVC rejected (regexp)', rejects(fn() => echoo_validate_checkout(['cvc' => '12'] + $checkout), 'cvc'));
t('checkout: Amex needs a 4-digit CVC', rejects(fn() => echoo_validate_checkout(['cardNumber' => '378282246310005', 'cvc' => '123'] + $checkout), 'cvc'));
t('checkout: unknown pickup point rejected (whitelist)', rejects(fn() => echoo_validate_checkout(['pickupPoint' => 'parking'] + $checkout), 'pickupPoint'));
t('checkout: delivery needs an address', rejects(fn() => echoo_validate_checkout(['fulfillment' => 'delivery'] + $checkout), 'address'));
t('checkout: cash order needs no card fields', echoo_validate_checkout(['method' => 'cash', 'cardNumber' => '', 'cvc' => ''] + $checkout)['cardNumber'] === null);
t('checkout: phone with letters rejected', rejects(fn() => echoo_validate_checkout(['phone' => 'call me'] + $checkout), 'phone'));
t('card brand: Visa / Mastercard / Amex', echoo_card_brand('4242424242424242') === 'Visa'
    && echoo_card_brand('5555555555554444') === 'Mastercard' && echoo_card_brand('378282246310005') === 'American Express');
$declined = null;
try { echoo_charge_demo_card('4000000000000002'); } catch (EchooPaymentException $e) { $declined = $e; }
t('declined test card → EchooPaymentException with HTTP 402', $declined !== null && $declined->status() === 402 && $declined->reason() === 'card_declined');
t('a real-looking card that is not a test card is refused (422)', rejects(fn() => echoo_charge_demo_card('4111111111111111'), 'cardNumber'));
t('only brand + last 4 digits come back from the demo charge', echoo_charge_demo_card('4242424242424242') === ['brand' => 'Visa', 'last4' => '4242']);
t('order status: only Completed / Cancelled allowed', rejects(fn() => echoo_validate_order_status(['id' => 'o-001', 'status' => 'Paid']), 'status'));
t('prefs: lang sq + theme dark accepted', echoo_validate_prefs(['lang' => 'sq', 'theme' => 'dark']) === ['lang' => 'sq', 'theme' => 'dark', 'cookies' => null]);
t('prefs: unknown language ignored, valid theme kept', echoo_validate_prefs(['lang' => 'fr', 'theme' => 'light']) === ['lang' => null, 'theme' => 'light', 'cookies' => null]);
t('prefs: cookie banner answer accepted on its own', echoo_validate_prefs(['cookies' => 'essential']) === ['lang' => null, 'theme' => null, 'cookies' => 'essential']);
t('prefs: unknown cookie answer → 422', (function () { try { echoo_validate_prefs(['cookies' => 'everything']); } catch (EchooValidationException) { return true; } return false; })());
t('cookie consent: no cookie → not answered yet (banner shows)', echoo_cookie_consent() === null);

// Translations (English ⇄ Albanian) — one dictionary for PHP and JavaScript.
t('translation: Albanian dictionary has entries', count(echoo_translations('sq')) > 100);
t('translation: placeholder filled after translating', echoo_t('Welcome back, {name}.', ['name' => 'Leon'], 'sq') === str_replace('{name}', 'Leon', echoo_translations('sq')['Welcome back, {name}.'] ?? 'x'));
t('translation: unknown text stays English', echoo_t('Zebra crossing 42', [], 'sq') === 'Zebra crossing 42');
t('money format: €12.50 / 12,50 €', echoo_format_money(12.5, 'en') === '€12.50' && echoo_format_money(12.5, 'sq') === '12,50 €');
t('date format: Albanian month names (multidimensional array)', str_contains(echoo_format_datetime('2026-12-24T12:00:00Z', 'sq'), 'dhjetor'));

t('initials "Leon Hoxha" → LH', echoo_initials('Leon Hoxha') === 'LH');
t('slug "Computer Science!" → computer-science', echoo_slug('Computer Science!') === 'computer-science');
t('ISO time for JavaScript', echoo_iso_time('2025-05-20 10:15:00.000') === '2025-05-20T10:15:00.000Z');
t('upload name filter blocks ../', !echoo_valid_upload_name('../config.php'));
t('image URL round-trip', echoo_upload_name_from_url(echoo_image_url(str_repeat('a', 32) . '.jpg')) === str_repeat('a', 32) . '.jpg');

$routes = require ECHOO_BACKEND . '/routes.php';
t('every route handler exists', array_filter($routes, fn($r) => !function_exists($r['handler'])) === []);
t('visitor cannot use auth actions', !in_array('favorite.toggle', echoo_actions_for_role($routes, null), true));
t('every user can buy AND sell', array_diff(['order.create', 'book.save', 'book.status', 'book.delete'], echoo_actions_for_role($routes, 'user')) === []);
t('visitors and admins cannot list books', !in_array('book.save', echoo_actions_for_role($routes, null), true) && !in_array('book.save', echoo_actions_for_role($routes, 'admin'), true));
t('user cannot use admin actions', !in_array('admin.user.delete', echoo_actions_for_role($routes, 'user'), true));
t('one user account: old buyer/seller roles count as user', echoo_role('buyer') === 'user' && echoo_role('seller') === 'user' && echoo_role('admin') === 'admin');
t('role switching is gone', !isset($routes['role.switch']) && !function_exists('echoo_action_role_switch'));
t('admin can use admin actions', in_array('category.add', echoo_actions_for_role($routes, 'admin'), true));
t('unknown audience is denied', !echoo_role_allows('admin', 'superuser'));
t('every POST action is not public except login/register/preferences',
    array_keys(array_filter($routes, fn($r) => $r['method'] === 'POST' && $r['audience'] === 'public')) === ['auth.login', 'auth.register', 'prefs.save']);
t('chat is gone: no message action, no message validator', !isset($routes['message.send']) && !function_exists('echoo_validate_message'));
$ids = fn(?string $role, string $group) => array_column(array_filter(echoo_site_menu($role), fn($i) => in_array($group, $i['groups'], true)), 'id');
t('menu: visitors see Log in, not My orders', in_array('login', $ids(null, 'mobile'), true) && !in_array('orders', $ids(null, 'mobile'), true));
t('menu: user sidebar has buying and selling links', array_diff(['explore', 'favorites', 'orders', 'listings', 'add'], $ids('user', 'sidebar')) === []);
t('menu: admins get no selling links', array_intersect(['listings', 'add'], $ids('admin', 'sidebar')) === []);
t('menu: only admins get the admin console link', in_array('admin-page', $ids('admin', 'account'), true) && !in_array('admin-page', $ids('user', 'account'), true));

t('status 404 = Client error', echoo_status_class(404) === 'Client error');
t('status 503 = Server error', echoo_status_class(503) === 'Server error');
t('release check: production without HTTPS fails', in_array('HTTPS must be enabled in production.',
    echoo_release_problems(['environment' => 'production', 'release' => [], 'db' => ['user' => 'root', 'pass' => '']]), true));
t('release check: development config is fine', echoo_release_problems(['environment' => 'development']) === []);
t('SQL files split into statements', count(echoo_sql_statements(ECHOO_BACKEND . '/sql/03-triggers-audit.sql')) === 21);
t('notices.txt is read with fopen/fgets/fclose', count(echoo_read_notices('en')) >= 1);
t('Albanian notices are read for sq', (echoo_read_notices('sq')[0] ?? '') !== (echoo_read_notices('en')[0] ?? ''));

$sf = echoo_validate_search(['q' => 'calc', 'sort' => 'DROP TABLE', 'category' => "x' OR 1", 'min' => 'abc', 'max' => '30', 'condition' => 'Mint']);
t('search: unknown sort falls back to recent', $sf['sort'] === 'recent');
t('search: bad category / condition dropped', $sf['category'] === '' && $sf['condition'] === '');
t('search: min "abc" ignored, max 30 kept', $sf['min'] === null && $sf['max'] === 30.0);
t('search: LIKE wildcards escaped', echoo_like('100%_x') === '%100\\%\\_x%');

echo PHP_EOL, "B. Encryption (Java 7)", PHP_EOL;
try {
    $package = echoo_encrypt('Takohemi te biblioteka në 14:00?');
    t('encrypt → decrypt gives the same text (UTF-8)', echoo_decrypt($package) === 'Takohemi te biblioteka në 14:00?');
    t('same text encrypts differently each time (fresh IV)', echoo_encrypt('x') !== echoo_encrypt('x'));
    $raw = base64_decode(substr($package, 3), true);
    $raw[12] = chr(ord($raw[12]) ^ 1); // flip one bit of the TAG
    $tampered = false;
    try {
        echoo_decrypt('v1:' . base64_encode($raw));
    } catch (RuntimeException) {
        $tampered = true;
    }
    t('one flipped bit is detected', $tampered);

    // Java 4 write + Java 2 read: a receipt round-trip (file removed afterwards).
    $fake = ['reference' => 'ECH-QATEST01', 'createdAt' => '2026-12-24T12:00:00.000Z', 'status' => 'Paid', 'title' => 'QA Book',
        'price' => 10.0, 'shipping' => 3.0, 'total' => 13.0, 'method' => 'card', 'cardBrand' => 'Visa', 'cardLast4' => '4242',
        'fulfillment' => 'delivery', 'pickupPoint' => null, 'contact' => ['name' => 'QA Buyer', 'address' => 'Rr. Agim Ramadani 1', 'city' => 'Prishtinë', 'postcode' => '10000']];
    $receipt = echoo_write_receipt($fake, 'QA Seller', 'en');
    $h = fopen($receipt, 'rb'); $pdf = ''; while (!feof($h)) { $pdf .= (string)fread($h, 8192); } fclose($h);
    t('receipt is a .pdf file written and read back', str_ends_with($receipt, 'ECH-QATEST01.pdf') && strlen($pdf) === filesize($receipt));
    preg_match('/startxref\n(\d+)\n%%EOF\n$/', $pdf, $xref);
    preg_match_all('/^(\d{10}) 00000 n $/m', $pdf, $offsets);
    $objectsOk = $offsets[1] !== [];
    foreach ($offsets[1] as $i => $offset) {
        $objectsOk = $objectsOk && str_starts_with(substr($pdf, (int)$offset), ($i + 1) . ' 0 obj');
    }
    t('PDF structure: header, xref offsets point at every object, %%EOF', str_starts_with($pdf, '%PDF-1.4') && isset($xref[1]) && substr($pdf, (int)$xref[1], 4) === 'xref' && $objectsOk);
    t('PDF holds the reference and the amounts (Windows-1252 €)', str_contains($pdf, '(ECH-QATEST01') && str_contains($pdf, "(\x8013.00)") && str_contains($pdf, "(\x803.00)"));
    t('PDF shows only the last 4 card digits', str_contains($pdf, "Visa \x95\x95\x95\x95 4242") && !str_contains($pdf, '4242424242424242'));
    $sq = echoo_receipt_pdf($fake, 'QA Seller', 'sq');
    t('Albanian receipt: Fatura, 13,00 €, ë as one byte', str_contains($sq, '(Fatura)') && str_contains($sq, "(13,00 \x80)") && str_contains($sq, "Shk\xEBmbim"));
    $writer = new EchooPdf(420, 595);
    $long = $writer->wrap(str_repeat('Introduction to Algorithms ', 12), 'serif-bold', 16, 330, 2);
    t('long titles stop after 2 lines with an ellipsis', count($long) === 2 && str_ends_with($long[1], '…'));
    t('font metrics: ë is as wide as e, digits are equal', $writer->width('ë', 'sans', 10) === $writer->width('e', 'sans', 10) && $writer->width('1', 'serif', 10) === $writer->width('8', 'serif', 10));
    @unlink($receipt);
} catch (RuntimeException $e) {
    t('encryption key exists (run install.php first)', false);
}

echo PHP_EOL, "C. Database — inside a transaction that is rolled back", PHP_EOL;
try {
    $db = echoo_db();
    $db->beginTransaction();
    try {
        $arta = echoo_call('sp_find_user_by_email', ['  ARTA@student.echoo ']);
        t('sp_find_user_by_email ignores case/spaces', ($arta[0]['id'] ?? '') === 'u-arta');
        t('demo password matches its hash', password_verify((string)echoo_config()['demo_password'], (string)($arta[0]['password_hash'] ?? '')));
        $counts = array_column(echoo_call('sp_category_counts'), 'total', 'id');
        t('sp_category_counts returns every subject', count($counts) === (int)$db->query('SELECT COUNT(*) FROM categories')->fetchColumn());

        $db->exec("INSERT INTO users (id,name,email,password_hash,role,joined) VALUES ('u-qa','QA Test','  QA@Echoo.TEST ','x','user',CURDATE())");
        t('trigger trg_users_bi lowercases emails', $db->query("SELECT email FROM users WHERE id='u-qa'")->fetchColumn() === 'qa@echoo.test');

        $db->exec("INSERT INTO books (id,seller_id,title,author,isbn,category_id,description,price,listed_on)
                   VALUES ('b-qa','u-qa','QA Book','QA','9780000000000','other','x',10,CURDATE())");
        $db->exec("UPDATE books SET price = 12, status = 'Sold' WHERE id = 'b-qa'");
        $db->exec("DELETE FROM books WHERE id = 'b-qa'");
        $actions = $db->query("SELECT action FROM audit_books WHERE book_id='b-qa' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        t('triggers audit INSERT, UPDATE, DELETE', $actions === ['INSERT', 'UPDATE', 'DELETE']);
        $upd = $db->query("SELECT price_before, price_after, status_after FROM audit_books WHERE book_id='b-qa' AND action='UPDATE'")->fetch();
        t('UPDATE audit keeps OLD and NEW values', $upd && $upd['price_before'] === '10.00' && $upd['price_after'] === '12.00' && $upd['status_after'] === 'Sold');

        // Orders: trg_orders_ai / trg_orders_au keep the book status in step (Java 6).
        $db->exec("INSERT INTO books (id,seller_id,title,author,isbn,category_id,description,price,listed_on)
                   VALUES ('b-qa2','u-qa','QA Book 2','QA','9780000000001','other','x',15,CURDATE())");
        $db->exec("INSERT INTO orders (id,reference,book_id,buyer_id,seller_id,book_title,book_price,total,payment_method,fulfillment,contact_encrypted,status,created_at)
                   VALUES ('o-qa','ECH-QAQAQAQA','b-qa2','u-arta','u-qa','QA Book 2',15,15,'cash','pickup','x','Pending',UTC_TIMESTAMP(3))");
        $status = fn() => $db->query("SELECT status FROM books WHERE id='b-qa2'")->fetchColumn();
        t('trigger: a cash order reserves the book', $status() === 'Reserved');
        $db->exec("UPDATE orders SET status='Cancelled' WHERE id='o-qa'");
        t('trigger: cancelling puts the book back on the shelf', $status() === 'Available');
        $db->exec("UPDATE orders SET status='Completed' WHERE id='o-qa'");
        t('trigger: completing marks the book sold', $status() === 'Sold');
        t('trigger chain: order changes appear in audit_books', (int)$db->query("SELECT COUNT(*) FROM audit_books WHERE book_id='b-qa2' AND action='UPDATE'")->fetchColumn() >= 3);
        t('state: a user gets listings, orders and sales together', (function () {
            $state = echoo_build_state(['role' => 'user'] + echoo_find_user_by_id('u-qa'));
            return ($state['sales']['count'] ?? 0) === 1 && in_array('book.save', $state['allowedActions'], true) && in_array('order.create', $state['allowedActions'], true);
        })());
        t('sp_user_orders returns the seller\'s sale with my_role', (echoo_call('sp_user_orders', ['u-qa'])[0]['my_role'] ?? '') === 'seller');
        $db->prepare('CALL sp_seller_revenue(:id, @s, @r)')->execute(['id' => 'u-qa']);
        $rev = $db->query('SELECT @s AS s, @r AS r')->fetch();
        t('sp_seller_revenue OUT parameters (1 sale, 15.00)', (int)$rev['s'] === 1 && (float)$rev['r'] === 15.0);
        t('sp_marketplace_stats counts orders and revenue', isset(echoo_marketplace_stats()['orders_total'], echoo_marketplace_stats()['revenue_total']));

        $stmt = $db->prepare('CALL sp_count_user_listings(:id, @n)');
        $stmt->execute(['id' => 'u-arta']);
        t('sp_count_user_listings OUT parameter', (int)$db->query('SELECT @n')->fetchColumn() > 0);

        $dup = false;
        try {
            $db->exec("INSERT INTO users (id,name,email,password_hash,joined) VALUES ('u-qa2','QA','qa@echoo.test','x',CURDATE())");
        } catch (PDOException $e) {
            $dup = $e->getCode() === '23000';
        }
        t('duplicate email blocked by UNIQUE index', $dup);

        // Explore search in MySQL (moved from JavaScript).
        $ids = fn(array $f) => array_column(echoo_search_books(echoo_validate_search($f))['books'], 'id');
        t('search: "calculus" finds b-002', in_array('b-002', $ids(['q' => 'calculus']), true));
        t('search: sold books are hidden', !in_array('b-011', $ids([]), true));
        $prices = array_column(echoo_search_books(echoo_validate_search(['sort' => 'price_asc']))['books'], 'price');
        $sorted = $prices; sort($sorted);
        t('search: price_asc is sorted by MySQL', $prices === $sorted && count($prices) > 3);
        t('search: university=1 skips schools', array_filter(
            echoo_search_books(echoo_validate_search(['university' => '1']))['books'],
            fn($b) => stripos($b['university'], 'school') !== false) === []);
        t("search: ' OR '1'='1 finds nothing (and no SQL error)", $ids(['q' => "' OR '1'='1"]) === []);
        $overview = echoo_admin_overview(echoo_build_state(null)['categories']);
        t('admin overview: 7 days of activity from audit_books', count($overview['activity']) === 7);
        t('admin overview: counts today\'s new listing (from this test)', end($overview['activity'])['listed'] >= 1);

        // SQL injection attempt is stored as harmless text (prepared statement — Java 8).
        $evil = "x' OR '1'='1";
        $stmt = $db->prepare('SELECT COUNT(*) FROM users WHERE email = :e');
        $stmt->execute(['e' => $evil]);
        t("prepared statement: ' OR '1'='1 matches nothing", (int)$stmt->fetchColumn() === 0);

        // Universities (Java 5 + 6): the admin's list, fed by two triggers.
        $admin = ['id' => 'u-admin', 'role' => 'admin', 'name' => 'Echoo Admin'];
        $uni = function (string $name) use ($db): ?array {
            $s = $db->prepare('SELECT * FROM universities WHERE name = ?');
            $s->execute([$name]);
            return $s->fetch() ?: null;
        };
        $db->exec("INSERT INTO books (id,seller_id,title,author,isbn,category_id,description,price,listed_on,university)
                   VALUES ('b-qa3','u-qa','QA Book 3','QA','9780000000002','other','x',9,CURDATE(),'QA Test University')");
        $new = $uni('QA Test University');
        t('trigger: a university a seller types lands on the list as new', $new !== null && (int)$new['reviewed'] === 0 && $new['added_by'] === 'u-qa');
        $db->exec("INSERT INTO books (id,seller_id,title,author,isbn,category_id,description,price,listed_on,university)
                   VALUES ('b-qa4','u-qa','QA Book 4','QA','9780000000003','other','x',9,CURDATE(),'qa test university')");
        t('the list ignores upper/lower case: no duplicate row', (int)$db->query("SELECT COUNT(*) FROM universities WHERE name = 'QA Test University'")->fetchColumn() === 1);
        t('typed names get the list\'s spelling: "  university   of tirana " → "University of Tirana"', echoo_canonical_university('  university   of tirana ') === 'University of Tirana');
        $suggestions = echoo_build_state(null)['universities'];
        t('state: suggestions hold checked universities only', in_array('University of Tirana', $suggestions, true) && !in_array('QA Test University', $suggestions, true));
        echoo_action_university_approve(['id' => (string)$new['id']], $admin);
        t('admin: Keep marks a new university as checked', (int)($uni('QA Test University')['reviewed'] ?? 0) === 1);
        $msg = echoo_action_university_rename(['id' => (string)$new['id'], 'name' => 'UNIVERSITY OF TIRANA'], $admin)['message'];
        $moved = $db->query("SELECT university FROM books WHERE id IN ('b-qa3','b-qa4')")->fetchAll(PDO::FETCH_COLUMN);
        t('admin: renaming to a name on the list merges (both books move, duplicate gone)', $uni('QA Test University') === null && $moved === ['University of Tirana', 'University of Tirana'] && str_contains($msg, '2 books'));
        $tirana = $uni('University of Tirana');
        $refused = null;
        try { echoo_action_university_delete(['id' => (string)$tirana['id']], $admin); } catch (EchooHttpException $e) { $refused = $e->status(); }
        t('admin: a university books still use cannot be removed (409)', $refused === 409);
        $dup = null;
        try { echoo_action_university_add(['name' => 'university of tirana'], $admin); } catch (EchooHttpException $e) { $dup = $e->status(); }
        t('admin: adding a name already on the list → 409', $dup === 409);
        echoo_action_university_add(['name' => 'QA Empty University'], $admin);
        $empty = $uni('QA Empty University');
        echoo_action_university_delete(['id' => (string)($empty['id'] ?? 0)], $admin);
        t('admin: add a university, then remove it (no books use it)', $empty !== null && (int)$empty['reviewed'] === 1 && $uni('QA Empty University') === null);
        $listed = array_column(echoo_call('sp_university_list'), 'books', 'name');
        t('sp_university_list counts the books of each university', (int)($listed['University of Tirana'] ?? 0) >= 3);
    } finally {
        $db->rollBack(); // leave the real data exactly as it was
    }
    t('rollback left no QA rows behind', (int)$db->query("SELECT COUNT(*) FROM users WHERE id LIKE 'u-qa%'")->fetchColumn() === 0
        && (int)$db->query("SELECT COUNT(*) FROM universities WHERE name LIKE 'QA %'")->fetchColumn() === 0);
} catch (EchooHttpException $e) {
    echo "  SKIP  database tests — ", $e->getMessage(), PHP_EOL;
}

echo PHP_EOL, "D. Release checklist for THIS configuration (Java 12)", PHP_EOL;
$problems = echoo_release_problems(echoo_config());
$env = (string)echoo_config()['environment'];
if ($problems === []) {
    echo "  OK    environment={$env}: nothing blocks a release", PHP_EOL;
} else {
    foreach ($problems as $problem) {
        echo "  TODO  {$problem}", PHP_EOL;
    }
}

$passed = count(array_filter($results));
$total = count($results);
echo PHP_EOL, "Summary: {$passed}/{$total} passed", ($passed === $total ? ' ✓' : ' ✗'), PHP_EOL;
exit($passed === $total ? 0 : 1);
