<?php
/**
 * =====================================================================
 * ECHOO · backend/lib/http.php — HTTP status codes, headers, JSON
 * ---------------------------------------------------------------------
 * WHAT:  Small helpers for talking HTTP: send a JSON answer with the
 *        correct status code, add security headers, read the JSON body
 *        the frontend sends, and name a status class (2xx/4xx/5xx).
 * WHY:   The frontend decides what to do from the status code
 *        (401 → go to login, 422 → show the form error, 500 → toast).
 *        Security headers stop the browser from guessing file types or
 *        letting other sites frame Echoo.
 * COURSE: Java 12 (java12-http-status.php, awd12_klasifiko_statusin(),
 *        hosting-demo bootstrap headers: nosniff, Referrer-Policy,
 *        X-Frame-Options, Cache-Control: no-store).
 * CONNECTS TO: api/index.php, api/health.php, api/image.php,
 *        lib/errors.php (500 fallback), assets/js/api.js (reads JSON).
 * =====================================================================
 */
declare(strict_types=1);

/** Headers sent with every API answer. */
function echoo_security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Frame-Options: SAMEORIGIN');
    header('Cache-Control: no-store');
}

/**
 * Sends a JSON response and stops the script.
 * JSON_THROW_ON_ERROR: if encoding fails we find out (Java 10) instead of
 * silently sending an empty body.
 */
function echoo_send_json(int $status, array $payload): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echoo_security_headers();
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

/** Same classification as awd12_klasifiko_statusin() in Java 12. */
function echoo_status_class(int $status): string
{
    return match (true) {
        $status >= 200 && $status < 300 => 'Success',
        $status >= 300 && $status < 400 => 'Redirect',
        $status >= 400 && $status < 500 => 'Client error',
        $status >= 500 && $status < 600 => 'Server error',
        default => 'Unknown status',
    };
}

/**
 * Release checklist — awd12_kontrollo_release() from Java 12.
 * Returns a list of problems (empty = ready). Only names of checks, never
 * secrets. Used by tests/qa.php before you publish Echoo on real hosting.
 */
function echoo_release_problems(array $config): array
{
    $problems = [];
    $env = (string)($config['environment'] ?? '');
    $release = (array)($config['release'] ?? []);
    if (!in_array($env, ['development', 'staging', 'production'], true)) {
        $problems[] = 'environment must be development, staging or production.';
    }
    if ($env === 'production') {
        if (($release['https'] ?? false) !== true)                          { $problems[] = 'HTTPS must be enabled in production.'; }
        if (($release['display_errors'] ?? true) !== false)                 { $problems[] = 'display_errors must be off.'; }
        if (($release['private_config_outside_webroot'] ?? false) !== true) { $problems[] = 'backend/ should live outside the public web folder.'; }
        if (($release['backup_verified'] ?? false) !== true)                { $problems[] = 'A database backup must be restored once as a test.'; }
        if (($config['db']['user'] ?? '') === 'root' || ($config['db']['pass'] ?? '') === '') {
            $problems[] = 'Do not use MySQL root or an empty password in production.';
        }
        if (is_file(dirname(ECHOO_BACKEND) . '/api/install.php')) {
            $problems[] = 'Delete api/install.php on the live server.';
        }
    }
    return $problems;
}

/**
 * Reads the JSON body of a POST request.
 * We require Content-Type: application/json. A plain HTML form on another
 * website cannot send that type, which is one more wall against CSRF
 * (the CSRF token in lib/auth.php is the main one).
 */
function echoo_read_json_body(int $maxBytes = 12_000_000): array
{
    $type = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (!str_starts_with($type, 'application/json')) {
        throw new EchooHttpException(415, 'Requests must be sent as JSON.');
    }
    $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length > $maxBytes) {
        throw new EchooHttpException(413, 'That request is too large. Try smaller photos.');
    }
    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if ($raw === false || strlen($raw) > $maxBytes) {
        throw new EchooHttpException(413, 'That request is too large. Try smaller photos.');
    }
    if (trim($raw) === '') {
        return [];
    }
    try {
        $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new EchooHttpException(400, 'The request could not be read.');
    }
    if (!is_array($data)) {
        throw new EchooHttpException(400, 'The request could not be read.');
    }
    return $data;
}
