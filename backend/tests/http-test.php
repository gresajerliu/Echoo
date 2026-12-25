<?php
/**
 * =====================================================================
 * ECHOO · backend/tests/http-test.php — tests the RUNNING website
 * ---------------------------------------------------------------------
 * WHAT:  Sends real HTTP requests to Echoo (like a browser would) and
 *        checks the status codes and answers:
 *          health 200 · private files + components 403 · search 200 ·
 *          unknown action 404 ·
 *          wrong method 405 · POST without CSRF 403 · wrong password 422 ·
 *          visitor → protected action 401 · login 200 · buyer → admin 403 ·
 *          logout 200
 *        Nothing is changed in the database except a login/logout.
 * WHY:   qa.php tests the PHP functions; this tests the whole chain —
 *        Apache, .htaccess, sessions, cookies, router — the way users hit it.
 * COURSE: Java 12 (functional/HTTP testing, hosting-demo/tests/test-http.php,
 *        java12-http-status.php: expected status per situation).
 * HOW TO RUN (Apache + MySQL running, Echoo installed):
 *        C:\xampp\php\php.exe backend\tests\http-test.php http://localhost/Echoo/
 * CONNECTS TO: api/index.php, api/health.php, backend/.htaccess.
 * =====================================================================
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$base = rtrim($argv[1] ?? 'http://localhost/Echoo/', '/') . '/';
$cookies = [];
$pass = 0;
$fail = 0;

/** Minimal HTTP client with a cookie jar (no extensions needed). */
function http(string $method, string $url, ?array $json = null, array $headers = []): array
{
    global $cookies;
    $lines = ['Accept: application/json'];
    if ($cookies) {
        $lines[] = 'Cookie: ' . implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($cookies), $cookies));
    }
    if ($json !== null) {
        $lines[] = 'Content-Type: application/json';
    }
    foreach ($headers as $k => $v) {
        $lines[] = "$k: $v";
    }
    $context = stream_context_create(['http' => [
        'method' => $method, 'header' => implode("\r\n", $lines),
        'content' => $json !== null ? json_encode($json) : null,
        'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10,
    ]]);
    $body = @file_get_contents($url, false, $context);
    $responseHeaders = $http_response_header ?? [];
    $status = 0;
    foreach ($responseHeaders as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
            $status = (int)$m[1];
        } elseif (preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $h, $m)) {
            if ($m[2] === '' || $m[2] === 'deleted') {
                unset($cookies[$m[1]]);              // PHP deletes a cookie by sending "deleted" + a past date
            } else {
                $cookies[$m[1]] = $m[2];
            }
        }
    }
    return [$status, json_decode((string)$body, true)];
}

function expect(string $name, int $expected, int $actual): void
{
    global $pass, $fail;
    $ok = $expected === $actual;
    $ok ? $pass++ : $fail++;
    printf("  %s  %-48s expected %d, got %d%s", $ok ? 'PASS' : 'FAIL', $name, $expected, $actual, PHP_EOL);
}

echo "Testing {$base}", PHP_EOL;
$api = $base . 'api/index.php?action=';

[$s] = http('GET', $base . 'api/health.php');                   expect('health check', 200, $s);
[$s] = http('GET', $base . 'backend/config.php');               expect('backend/config.php is private', 403, $s);
[$s] = http('GET', $base . 'backend/sql/01-schema.sql');        expect('SQL files are private', 403, $s);
[$s] = http('GET', $api . 'does.not.exist');                    expect('unknown action', 404, $s);
[$s] = http('GET', $api . 'book.save');                         expect('GET on a POST action', 405, $s);
[$s] = http('GET', $base . 'components/head.php');             expect('components are not pages', 403, $s);
[$s] = http('GET', $base . 'admin.php');                        expect('admin.php for a visitor → login', 303, $s);
[$s] = http('GET', $api . 'books.search&q=calculus&sort=price_asc');
                                                                 expect('search in MySQL', 200, $s);
[$s, $state] = http('GET', $api . 'state');                     expect('state for a visitor', 200, $s);
$csrf = (string)($state['state']['csrf'] ?? '');
[$s] = http('POST', $api . 'message.send', ['text' => 'hi'], ['X-CSRF-Token' => $csrf]);
                                                                 expect('chat is gone (message.send)', 404, $s);
// Java 7 cookies + consent: before the banner is answered, choices live in the session only.
expect('cookie banner not answered yet', 1, (int)(array_key_exists('cookies', $state['state'] ?? []) && $state['state']['cookies'] === null));
[$s, $r] = http('POST', $api . 'prefs.save', ['lang' => 'sq', 'theme' => 'dark'], ['X-CSRF-Token' => $csrf]);
                                                                 expect('visitor saves language + theme', 200, $s);
expect('no consent → no language cookie, kept in the session', 1, (int)(!isset($cookies['echoo_lang']) && ($r['state']['lang'] ?? '') === 'sq'));
[$s, $r] = http('POST', $api . 'prefs.save', ['cookies' => 'all'], ['X-CSRF-Token' => $csrf]);
expect('accept cookies → consent + language cookies set', 1, (int)($s === 200 && ($cookies['echoo_cookies'] ?? '') === 'all' && ($cookies['echoo_lang'] ?? '') === 'sq' && ($r['state']['cookies'] ?? '') === 'all'));
[$s, $r] = http('POST', $api . 'prefs.save', ['cookies' => 'essential'], ['X-CSRF-Token' => $csrf]);
expect('only essentials → language cookie deleted, still Albanian', 1, (int)($s === 200 && !isset($cookies['echoo_lang']) && ($cookies['echoo_cookies'] ?? '') === 'essential' && ($r['state']['lang'] ?? '') === 'sq'));
[$s] = http('POST', $api . 'prefs.save', ['cookies' => 'everything'], ['X-CSRF-Token' => $csrf]);
                                                                 expect('unknown cookie choice', 422, $s);
[$s] = http('POST', $api . 'prefs.save', ['lang' => 'en', 'theme' => 'system'], ['X-CSRF-Token' => $csrf]);
                                                                 expect('back to English', 200, $s);
[$s] = http('GET', $base . 'api/receipt.php?ref=ECH-DEMO2025');  expect('receipt for a visitor', 401, $s);
[$s] = http('POST', $api . 'auth.login', ['email' => 'leon@student.echoo', 'password' => 'echoo123']);
                                                                 expect('POST without CSRF token', 403, $s);
[$s] = http('POST', $api . 'favorite.toggle', ['id' => 'b-001'], ['X-CSRF-Token' => $csrf]);
                                                                 expect('visitor → protected action', 401, $s);
[$s] = http('POST', $api . 'auth.login', ['email' => 'leon@student.echoo', 'password' => 'wrong'], ['X-CSRF-Token' => $csrf]);
                                                                 expect('wrong password', 422, $s);
[$s, $r] = http('POST', $api . 'auth.login', ['email' => 'leon@student.echoo', 'password' => 'echoo123'], ['X-CSRF-Token' => $csrf]);
                                                                 expect('correct login', 200, $s);
$csrf = (string)($r['state']['csrf'] ?? '');
$roles = array_column($r['state']['users'] ?? [], 'role', 'id');
expect('three demo users + admin exist', 4, count(array_intersect_key($roles, array_flip(['u-leon', 'u-arta', 'u-dion', 'u-admin']))));
expect('demo user logs in as a user', 1, (int)(($r['data']['role'] ?? '') === 'user' && ($roles['u-leon'] ?? '') === 'user'));
[$s] = http('POST', $api . 'role.switch', ['role' => 'seller'], ['X-CSRF-Token' => $csrf]);
                                                                 expect('switching roles is gone', 404, $s);
[$s] = http('POST', $api . 'book.save', ['title' => ''], ['X-CSRF-Token' => $csrf]);
                                                                 expect('user may sell (empty form → 422, not 403)', 422, $s);

// Checkout — nothing below creates an order: every attempt is refused.
$books = $r['state']['books'] ?? [];
$other = array_values(array_filter($books, fn($b) => $b['status'] === 'Available' && $b['sellerId'] !== 'u-leon'))[0]['id'] ?? 'b-001';
$own = array_values(array_filter($books, fn($b) => $b['status'] === 'Available' && $b['sellerId'] === 'u-leon'))[0]['id'] ?? null;
$card = ['name' => 'Leon Hoxha', 'email' => 'leon@student.echoo', 'phone' => '+383 44 123 456', 'fulfillment' => 'pickup',
    'pickupPoint' => 'library', 'method' => 'card', 'cardName' => 'Leon Hoxha', 'expMonth' => '12', 'expYear' => (string)((int)date('Y') + 2), 'cvc' => '123'];
[$s, $r2] = http('POST', $api . 'order.create', ['bookId' => $other, 'cardNumber' => '4000 0000 0000 0002'] + $card, ['X-CSRF-Token' => $csrf]);
                                                                 expect('declined test card → 402', 402, $s);
[$s] = http('POST', $api . 'order.create', ['bookId' => $other, 'cardNumber' => '4242 4242 4242 4241'] + $card, ['X-CSRF-Token' => $csrf]);
                                                                 expect('mistyped card (Luhn) → 422', 422, $s);
if ($own !== null) {
    [$s] = http('POST', $api . 'order.create', ['bookId' => $own, 'cardNumber' => '4242 4242 4242 4242'] + $card, ['X-CSRF-Token' => $csrf]);
                                                                 expect('buying your own listing → 409', 409, $s);
}
[$s] = http('GET', $base . 'api/receipt.php?ref=ECH-ZZZZZZZZ');  expect('receipt of an unknown order', 404, $s);

[$s] = http('POST', $api . 'admin.user.delete', ['id' => 'u-arta'], ['X-CSRF-Token' => $csrf]);
                                                                 expect('student → admin action', 403, $s);
[$s] = http('POST', $api . 'university.add', ['name' => 'Hacker University'], ['X-CSRF-Token' => $csrf]);
                                                                 expect('student → add a university', 403, $s);
[$s] = http('GET', $api . 'admin.audit');                       expect('student → admin history', 403, $s);
[$s] = http('GET', $base . 'admin.php');                        expect('student → admin.php', 403, $s);
[$s] = http('POST', $api . 'auth.logout', [], ['X-CSRF-Token' => $csrf]);
                                                                 expect('logout', 200, $s);

echo PHP_EOL, "Summary: {$pass} passed, {$fail} failed", PHP_EOL;
exit($fail === 0 ? 0 : 1);
