<?php
/**
 * =====================================================================
 * ECHOO · backend/lib/auth.php — sessions, login, CSRF, remember-me
 * ---------------------------------------------------------------------
 * WHAT:  Everything about WHO is using Echoo:
 *          * starts a hardened PHP session (Java 8)
 *          * CSRF token create/check (Java 8)
 *          * login with password_verify, logout, register hashing (Java 7/8)
 *          * re-checks the user's role and "active" flag in the DB on every
 *            request, and logs out after 30 idle minutes (Java 8)
 *          * "Remember me" cookie with a hashed token (Java 7 cookies)
 *          * language + light/dark preference cookies (Java 7 cookies)
 *          * the cookie banner's answer (echoo_cookies = all | essential):
 *            "all" keeps the preferences in one-year cookies, "essential"
 *            keeps them only in the session until the browser closes
 *          * slows down password guessing (5 failures → short wait)
 * WHY:   Before, the frontend stored the logged-in user ID in localStorage
 *        and compared plain-text passwords in JavaScript — anyone could
 *        type another ID into DevTools and "become" them. Now the server
 *        decides who you are, and the browser only holds an HttpOnly
 *        session cookie that JavaScript cannot read.
 * COURSE: Java 7 (setcookie with HttpOnly/SameSite/Secure, password_hash /
 *        password_verify, hash_equals, random_bytes),
 *        Java 8 (auth.php: session_start with strict mode, session name,
 *        cookie params, awd_csrf_token, awd_csrf_valid, awd_pastro_sesionin,
 *        awd_kerko_kycje: idle timeout + DB re-check, session_regenerate_id
 *        after login).
 * CONNECTS TO:
 *        * api/index.php: echoo_start_session(), echoo_current_user(),
 *          echoo_require_csrf().
 *        * actions.php: auth.login / auth.logout / auth.register.
 *        * repository.php: the CSRF token is sent to the frontend inside
 *          every state answer; assets/js/api.js sends it back in the
 *          X-CSRF-Token header.
 *        * sql/02-procedures.sql: sp_find_user_by_email (login lookup).
 *        * table remember_tokens (sql/01-schema.sql).
 * =====================================================================
 */
declare(strict_types=1);

const ECHOO_REMEMBER_COOKIE = 'ECHOO_REMEMBER';
const ECHOO_LANG_COOKIE     = 'echoo_lang';   // 'en' | 'sq'
const ECHOO_THEME_COOKIE    = 'echoo_theme';  // 'light' | 'dark' | 'system'
const ECHOO_THEMES          = ['light', 'dark', 'system'];
const ECHOO_CONSENT_COOKIE  = 'echoo_cookies'; // 'all' | 'essential' — the cookie banner's answer
const ECHOO_CONSENTS        = ['all', 'essential'];

/** True when the request came over HTTPS (then cookies get the Secure flag). */
function echoo_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

/**
 * Cookie path = the Echoo folder, e.g. "/Echoo/". Computed from the URL of
 * the script (…/Echoo/index.php and …/Echoo/api/index.php → /Echoo/), so
 * index.php and the API share ONE session, and it still works if you
 * rename the folder. Other apps in htdocs never receive Echoo's cookies.
 */
function echoo_cookie_path(): string
{
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $dir = str_replace('\\', '/', dirname($script));       // /Echoo  or  /Echoo/api
    if (basename($dir) === 'api') {
        $dir = str_replace('\\', '/', dirname($dir));     // api/*.php → project folder
    }
    return rtrim($dir, '/') . '/';
}

/** Shared options for every cookie Echoo sets. */
function echoo_cookie_options(int $expires): array
{
    return [
        'expires'  => $expires,
        'path'     => echoo_cookie_path(),
        'secure'   => echoo_is_https(),
        'httponly' => true,     // JavaScript cannot read it → XSS can't steal it
        'samesite' => 'Lax',    // not sent on cross-site POSTs
    ];
}

/** Starts the session with the Java 8 hardening settings. */
function echoo_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');   // reject made-up session IDs
    ini_set('session.use_only_cookies', '1');  // never accept the ID from the URL
    ini_set('session.use_trans_sid', '0');
    session_name((string)echoo_config()['session']['name']);
    $options = echoo_cookie_options(0);
    unset($options['expires']);
    session_set_cookie_params(['lifetime' => 0] + $options);
    session_start();
}

/* ------------------------------ CSRF -------------------------------- */

/** One random token per session (awd_csrf_token in Java 8). */
function echoo_csrf_token(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Every POST must send the token back in the X-CSRF-Token header.
 * hash_equals compares in constant time (no timing leaks).
 */
function echoo_require_csrf(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if (!is_string($sent) || !isset($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], $sent)) {
        throw new EchooHttpException(403, 'Your session expired. Please reload the page and try again.');
    }
}

/* --------------------------- who is logged in ----------------------- */

/**
 * There are two kinds of accounts: 'admin' and 'user'. Databases made
 * before every user could buy and sell still hold 'buyer' / 'seller';
 * both are simply users (install.php --upgrade converts them).
 */
function echoo_role(?string $stored): string
{
    return $stored === 'admin' ? 'admin' : 'user';
}

/**
 * Returns the logged-in user row, or null for a visitor.
 * Like awd_kerko_kycje() in Java 8 it:
 *   1. logs out after the idle limit,
 *   2. reloads role + active flag from MySQL (so an admin's change, or a
 *      deleted account, takes effect immediately),
 *   3. otherwise tries the remember-me cookie.
 * The result is cached; pass $refresh=true after login/logout.
 */
function echoo_current_user(bool $refresh = false): ?array
{
    static $cached = false;
    if ($cached !== false && !$refresh) {
        return $cached;
    }
    $cached = null;
    $id = $_SESSION['user_id'] ?? null;
    $now = time();
    $idle = (int)echoo_config()['session']['idle_seconds'];

    if (is_string($id) && $id !== '') {
        $last = (int)($_SESSION['last_activity'] ?? 0);
        if ($last > 0 && $now - $last <= $idle) {
            $user = echoo_find_user_by_id($id);
            if ($user !== null && (int)$user['active'] === 1) {
                $_SESSION['last_activity'] = $now;
                $user['role'] = echoo_role($user['role']);
                return $cached = $user;
            }
        }
        // Expired or no longer valid → forget the login but keep the session
        // (and its CSRF token) so the next form still works.
        unset($_SESSION['user_id'], $_SESSION['last_activity']);
    }

    $user = echoo_login_from_remember_cookie();
    if ($user !== null) {
        $user['role'] = echoo_role($user['role']);
    }
    return $cached = $user;
}

function echoo_find_user_by_id(string $id): ?array
{
    $stmt = echoo_db()->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/** Puts a user into the session after a successful login or registration. */
function echoo_start_user_session(string $userId, bool $rotateCsrf = true): void
{
    // New session ID after login → stops "session fixation" (Java 8).
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['last_activity'] = time();
    // Fresh CSRF token for a password login. (A silent remember-me login
    // keeps the current token, so a request already in flight still works.)
    if ($rotateCsrf) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

/* ------------------------------ login ------------------------------- */

/**
 * Checks email + password. Returns the user row or throws.
 * Uses the stored procedure sp_find_user_by_email (Java 5) and
 * password_verify (Java 7). The same error text is used for "no such
 * email" and "wrong password", so nobody can test which emails exist.
 */
function echoo_attempt_login(string $email, string $password, bool $remember): array
{
    echoo_login_throttle_check();
    $rows = echoo_call('sp_find_user_by_email', [$email]);
    $row = $rows[0] ?? null;
    $ok = $row !== null
        && (int)$row['active'] === 1
        && password_verify($password, (string)$row['password_hash']);

    if (!$ok) {
        echoo_login_throttle_fail();
        throw new EchooValidationException(['email' => 'That email and password combination was not found. Try a demo account below.']);
    }
    unset($_SESSION['login_fails'], $_SESSION['login_lock_until']);

    // If PHP's default algorithm got stronger since this hash was made,
    // quietly upgrade it now that we know the plain password.
    if (password_needs_rehash((string)$row['password_hash'], PASSWORD_DEFAULT)) {
        $stmt = echoo_db()->prepare('UPDATE users SET password_hash = :h WHERE id = :id');
        $stmt->execute(['h' => password_hash($password, PASSWORD_DEFAULT), 'id' => $row['id']]);
    }

    echoo_start_user_session((string)$row['id']);
    if ($remember) {
        echoo_issue_remember_token((string)$row['id']);
    } else {
        echoo_forget_remember_token();
    }
    return $row;
}

/**
 * Brute-force brake: after 5 wrong passwords in this session, wait 60 s.
 * (A determined attacker can start new sessions; on real hosting add a
 * per-IP limit in the web server too. This is the classroom version.)
 */
function echoo_login_throttle_check(): void
{
    $until = (int)($_SESSION['login_lock_until'] ?? 0);
    if ($until > time()) {
        throw new EchooHttpException(429, 'Too many attempts. Please wait a minute and try again.');
    }
}

function echoo_login_throttle_fail(): void
{
    $fails = (int)($_SESSION['login_fails'] ?? 0) + 1;
    $_SESSION['login_fails'] = $fails;
    if ($fails >= 5) {
        $_SESSION['login_lock_until'] = time() + 60;
        $_SESSION['login_fails'] = 0;
    }
}

/**
 * Logout = empty the session, delete its cookie, destroy it, delete the
 * remember-me token — awd_pastro_sesionin() from Java 8. Then start a new,
 * empty session so the page can keep working as a visitor.
 */
function echoo_logout(): void
{
    echoo_forget_remember_token();
    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 3600,
        'path'     => $params['path'],
        'domain'   => $params['domain'],
        'secure'   => (bool)$params['secure'],
        'httponly' => (bool)$params['httponly'],
        'samesite' => $params['samesite'] ?: 'Lax',
    ]);
    session_destroy();
    session_start();
    session_regenerate_id(true);
}

/* --------------------------- remember me ---------------------------- */

/**
 * Cookie value = selector:validator  (two random strings).
 * Database keeps the selector and SHA-256(validator). On return visits we
 * look the selector up and compare hashes with hash_equals. Because only
 * a hash is stored, a leaked database can't be used to log in.
 */
function echoo_issue_remember_token(string $userId): void
{
    $selector = bin2hex(random_bytes(12));   // 24 hex chars
    $validator = bin2hex(random_bytes(32));
    $days = (int)echoo_config()['session']['remember_days'];
    $expires = time() + $days * 86400;

    $stmt = echoo_db()->prepare(
        'INSERT INTO remember_tokens (selector, user_id, validator_hash, expires_at)
         VALUES (:s, :u, :h, FROM_UNIXTIME(:e))'
    );
    $stmt->execute(['s' => $selector, 'u' => $userId, 'h' => hash('sha256', $validator), 'e' => $expires]);
    setcookie(ECHOO_REMEMBER_COOKIE, $selector . ':' . $validator, echoo_cookie_options($expires));
}

/** Deletes this browser's remember-me token from DB and cookie. */
function echoo_forget_remember_token(): void
{
    $cookie = $_COOKIE[ECHOO_REMEMBER_COOKIE] ?? null;
    if (is_string($cookie) && preg_match('/^([a-f0-9]{24}):[a-f0-9]{64}$/', $cookie, $m)) {
        echoo_db()->prepare('DELETE FROM remember_tokens WHERE selector = :s')->execute(['s' => $m[1]]);
    }
    if ($cookie !== null) {
        setcookie(ECHOO_REMEMBER_COOKIE, '', echoo_cookie_options(time() - 3600));
        unset($_COOKIE[ECHOO_REMEMBER_COOKIE]);
    }
}

/** Logs the user in from a valid remember-me cookie, rotating the token. */
function echoo_login_from_remember_cookie(): ?array
{
    $cookie = $_COOKIE[ECHOO_REMEMBER_COOKIE] ?? null;
    if (!is_string($cookie) || !preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $cookie, $m)) {
        return null;
    }
    $db = echoo_db();
    $db->exec('DELETE FROM remember_tokens WHERE expires_at < UTC_TIMESTAMP()'); // housekeeping
    $stmt = $db->prepare('SELECT user_id, validator_hash FROM remember_tokens WHERE selector = :s LIMIT 1');
    $stmt->execute(['s' => $m[1]]);
    $token = $stmt->fetch();
    if ($token === false || !hash_equals((string)$token['validator_hash'], hash('sha256', $m[2]))) {
        echoo_forget_remember_token();
        return null;
    }
    $user = echoo_find_user_by_id((string)$token['user_id']);
    if ($user === null || (int)$user['active'] !== 1) {
        echoo_forget_remember_token();
        return null;
    }
    // One-time use: delete the old token and give the browser a new one.
    $db->prepare('DELETE FROM remember_tokens WHERE selector = :s')->execute(['s' => $m[1]]);
    echoo_start_user_session((string)$user['id'], false);
    echoo_issue_remember_token((string)$user['id']);
    return $user;
}

/** Hash for a new password (Java 7: password_hash, never md5/sha1). */
function echoo_hash_password(string $password): string
{
    return password_hash($password, PASSWORD_DEFAULT);
}

/* ------------------- language + theme + cookie consent ------------------- */

/**
 * The cookie banner's answer, from the echoo_cookies cookie:
 *   'all'        → language and theme are remembered in cookies for a year,
 *   'essential'  → only the cookies Echoo cannot work without (the session,
 *                  the remember-me login, this answer); language and theme
 *                  last until the browser is closed (kept in the session),
 *   null         → not answered yet: the banner is shown, and choices are
 *                  kept in the session until the visitor decides.
 */
function echoo_cookie_consent(): ?string
{
    $value = $_COOKIE[ECHOO_CONSENT_COOKIE] ?? null;
    return is_string($value) && in_array($value, ECHOO_CONSENTS, true) ? $value : null;
}

/** A preference ('lang' or 'theme') from its cookie, else from the session, else null. */
function echoo_stored_preference(string $key, string $cookie, array $allowed): ?string
{
    $fromCookie = $_COOKIE[$cookie] ?? null;
    if (is_string($fromCookie) && in_array($fromCookie, $allowed, true)) {
        return $fromCookie;
    }
    $fromSession = session_status() === PHP_SESSION_ACTIVE ? ($_SESSION['prefs'][$key] ?? null) : null;
    return is_string($fromSession) && in_array($fromSession, $allowed, true) ? $fromSession : null;
}

/**
 * The visitor's language: the echoo_lang cookie (or the session) if it holds
 * a known value, otherwise the browser's Accept-Language ("sq-AL,sq;q=0.9"
 * → Albanian), otherwise English. $set changes it for the rest of THIS
 * request (used right after prefs.save, because $_COOKIE only changes on
 * the next visit).
 */
function echoo_lang(?string $set = null): string
{
    static $lang = null;
    if ($set !== null && in_array($set, ECHOO_LANGS, true)) {
        $lang = $set;
    }
    if ($lang === null) {
        $lang = echoo_stored_preference('lang', ECHOO_LANG_COOKIE, ECHOO_LANGS);
        if ($lang === null) {
            $accept = strtolower((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
            $lang = str_starts_with($accept, 'sq') ? 'sq' : 'en';
        }
    }
    return $lang;
}

/** 'light', 'dark' or 'system' (follow the operating system) — default 'system'. */
function echoo_theme(?string $set = null): string
{
    static $theme = null;
    if ($set !== null && in_array($set, ECHOO_THEMES, true)) {
        $theme = $set;
    }
    if ($theme === null) {
        $theme = echoo_stored_preference('theme', ECHOO_THEME_COOKIE, ECHOO_THEMES) ?? 'system';
    }
    return $theme;
}

/** Deletes a cookie: same name and path, an expiry in the past. */
function echoo_forget_cookie(string $name): void
{
    if (isset($_COOKIE[$name])) {
        setcookie($name, '', echoo_cookie_options(time() - 3600));
        unset($_COOKIE[$name]);
    }
}

/**
 * Saves the preferences — Java 7 setcookie(), when the visitor accepted
 * cookies: one cookie each for a year, HttpOnly (JavaScript can't read or
 * change them; the page gets the values from the server inside the state),
 * SameSite=Lax, Secure on HTTPS, path limited to the Echoo folder.
 * Without that consent the values go into the SESSION instead (Java 8), so
 * they disappear when the browser is closed.
 * Because PHP reads them on every page, <html lang="sq" data-theme="dark">
 * is printed correctly from the very first byte — no flash of the wrong
 * language or a white page in dark mode.
 */
function echoo_save_preferences(?string $lang, ?string $theme): void
{
    $keep = echoo_cookie_consent() === 'all';
    foreach ([['lang', ECHOO_LANG_COOKIE, $lang], ['theme', ECHOO_THEME_COOKIE, $theme]] as [$key, $cookie, $value]) {
        if ($value === null) {
            continue;
        }
        if ($keep) {
            setcookie($cookie, $value, echoo_cookie_options(time() + 365 * 86400));
            $_COOKIE[$cookie] = $value;
        } else {
            echoo_forget_cookie($cookie);           // an old cookie would win over the session
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['prefs'][$key] = $value;
            }
        }
    }
    if ($lang !== null) {
        echoo_lang($lang);
    }
    if ($theme !== null) {
        echoo_theme($theme);
    }
}

/**
 * Stores the cookie banner's answer for a year (this cookie is essential:
 * without it the banner would come back on every page) and moves the
 * language/theme to where that answer says they belong:
 *   'all'       → session values become one-year cookies,
 *   'essential' → the preference cookies are deleted; the values stay in
 *                 the session until the browser is closed.
 */
function echoo_save_cookie_consent(string $choice): void
{
    if (!in_array($choice, ECHOO_CONSENTS, true)) {
        throw new InvalidArgumentException('Unknown cookie choice.');
    }
    $lang = echoo_stored_preference('lang', ECHOO_LANG_COOKIE, ECHOO_LANGS);
    $theme = echoo_stored_preference('theme', ECHOO_THEME_COOKIE, ECHOO_THEMES);

    setcookie(ECHOO_CONSENT_COOKIE, $choice, echoo_cookie_options(time() + 365 * 86400));
    $_COOKIE[ECHOO_CONSENT_COOKIE] = $choice;

    echoo_save_preferences($lang, $theme);
    if ($choice === 'all' && session_status() === PHP_SESSION_ACTIVE) {
        unset($_SESSION['prefs']);
    }
}
