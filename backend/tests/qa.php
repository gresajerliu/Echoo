<?php
/**
 * =====================================================================
 * ECHOO · backend/tests/qa.php — automatic checks you run from the CLI
 * ---------------------------------------------------------------------
 * WHAT:  Runs ~40 small tests and prints PASS/FAIL for each:
 *          A. pure functions (no DB): validation, helpers, menu rules,
 *             status classes, release checklist, SQL file splitting
 *          B. encryption: round-trip + one flipped bit must be rejected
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
t('register: cannot choose admin role', $r['role'] === 'buyer');
t('register: Albanian letters allowed in names', echoo_valid_person_name('Arbër Çollaku'));
t('register: digits in name rejected', rejects(fn() => echoo_validate_register(['name' => 'R2D2'] + $reg), 'name'));
t('register: short password rejected', rejects(fn() => echoo_validate_register(['password' => '123', 'confirm' => '123'] + $reg), 'password'));
t('register: mismatched confirm rejected', rejects(fn() => echoo_validate_register(['confirm' => 'other'] + $reg), 'confirm'));
t('register: bad email rejected', rejects(fn() => echoo_validate_register(['email' => 'not-an-email'] + $reg), 'email'));
t('message: empty text rejected', rejects(fn() => echoo_validate_message(['text' => '  ', 'to' => 'u-arta']), 'message'));
t('message: weird recipient id rejected', rejects(fn() => echoo_validate_message(['text' => 'hi', 'to' => "u-arta' OR 1=1"]), 'to'));

t('initials "Leon Hoxha" → LH', echoo_initials('Leon Hoxha') === 'LH');
t('slug "Computer Science!" → computer-science', echoo_slug('Computer Science!') === 'computer-science');
t('ISO time for JavaScript', echoo_iso_time('2025-05-20 10:15:00.000') === '2025-05-20T10:15:00.000Z');
t('upload name filter blocks ../', !echoo_valid_upload_name('../config.php'));
t('image URL round-trip', echoo_upload_name_from_url(echoo_image_url(str_repeat('a', 32) . '.jpg')) === str_repeat('a', 32) . '.jpg');

$routes = require ECHOO_BACKEND . '/routes.php';
t('every route handler exists', array_filter($routes, fn($r) => !function_exists($r['handler'])) === []);
t('visitor cannot use auth actions', !in_array('favorite.toggle', echoo_actions_for_role($routes, null), true));
t('buyer cannot use seller actions', !in_array('book.save', echoo_actions_for_role($routes, 'buyer'), true));
t('seller cannot use admin actions', !in_array('admin.user.delete', echoo_actions_for_role($routes, 'seller'), true));
t('admin can use admin actions', in_array('category.add', echoo_actions_for_role($routes, 'admin'), true));
t('unknown audience is denied', !echoo_role_allows('admin', 'superuser'));
t('every POST action is not public except login/register',
    array_keys(array_filter($routes, fn($r) => $r['method'] === 'POST' && $r['audience'] === 'public')) === ['auth.login', 'auth.register']);

t('status 404 = Client error', echoo_status_class(404) === 'Client error');
t('status 503 = Server error', echoo_status_class(503) === 'Server error');
t('release check: production without HTTPS fails', in_array('HTTPS must be enabled in production.',
    echoo_release_problems(['environment' => 'production', 'release' => [], 'db' => ['user' => 'root', 'pass' => '']]), true));
t('release check: development config is fine', echoo_release_problems(['environment' => 'development']) === []);
t('SQL files split into statements', count(echoo_sql_statements(ECHOO_BACKEND . '/sql/03-triggers-audit.sql')) === 12);
t('notices.txt is read', count(echoo_read_notices()) >= 1);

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

        $db->exec("INSERT INTO users (id,name,email,password_hash,role,joined) VALUES ('u-qa','QA Test','  QA@Echoo.TEST ','x','seller',CURDATE())");
        t('trigger trg_users_bi lowercases emails', $db->query("SELECT email FROM users WHERE id='u-qa'")->fetchColumn() === 'qa@echoo.test');

        $db->exec("INSERT INTO books (id,seller_id,title,author,isbn,category_id,description,price,listed_on)
                   VALUES ('b-qa','u-qa','QA Book','QA','9780000000000','other','x',10,CURDATE())");
        $db->exec("UPDATE books SET price = 12, status = 'Sold' WHERE id = 'b-qa'");
        $db->exec("DELETE FROM books WHERE id = 'b-qa'");
        $actions = $db->query("SELECT action FROM audit_books WHERE book_id='b-qa' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        t('triggers audit INSERT, UPDATE, DELETE', $actions === ['INSERT', 'UPDATE', 'DELETE']);
        $upd = $db->query("SELECT price_before, price_after, status_after FROM audit_books WHERE book_id='b-qa' AND action='UPDATE'")->fetch();
        t('UPDATE audit keeps OLD and NEW values', $upd && $upd['price_before'] === '10.00' && $upd['price_after'] === '12.00' && $upd['status_after'] === 'Sold');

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
    } finally {
        $db->rollBack(); // leave the real data exactly as it was
    }
    t('rollback left no QA rows behind', (int)$db->query("SELECT COUNT(*) FROM users WHERE id LIKE 'u-qa%'")->fetchColumn() === 0);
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
