<?php
/**
 * =====================================================================
 * ECHOO · api/index.php — the ONE door between the website and the data
 * ---------------------------------------------------------------------
 * WHAT:  A "front controller" / router. Every request from the browser
 *        comes here as  api/index.php?action=<name>  and goes through the
 *        same checks, in this order:
 *          1. the action exists in backend/routes.php     → else 404
 *          2. the HTTP method matches (GET/POST)           → else 405
 *          3. POST: JSON body + valid CSRF token           → else 415/403
 *          4. who is logged in (session / remember-me)
 *          5. the user's role may use this action          → else 401/403
 *          6. run the handler in backend/lib/actions.php
 *          7. answer with JSON: { ok, message, data, state }
 *        Any exception becomes a JSON error with the right status code.
 * WHY:   One door means one place to enforce security. No page can
 *        "forget" to check the login or the CSRF token, because no page
 *        talks to MySQL by itself.
 * COURSE: Java 8 (login + role check BEFORE any output, CSRF on every
 *        POST), Java 10 (try/catch around everything, specific catch
 *        blocks, logging), Java 11 (routes come from one config list),
 *        Java 12 (HTTP status codes 200/401/402/403/404/405/409/415/422/429/500/503).
 *        Error texts are translated with echoo_t() on the way out, so a
 *        visitor who chose Albanian gets Albanian error messages too.
 * CONNECTS TO:
 *        * backend/bootstrap.php (loads everything)
 *        * backend/routes.php (the list of actions)
 *        * assets/js/api.js — the frontend's fetch() calls land here
 * =====================================================================
 */
declare(strict_types=1);

require dirname(__DIR__) . '/backend/bootstrap.php';

try {
    // 1. Which action? Only letters, dots and dashes are accepted.
    $action = (string)($_GET['action'] ?? 'state');
    if (!preg_match('/^[a-z]+(\.[a-z]+){0,2}$/', $action)) {
        throw new EchooHttpException(404, 'Unknown action.');
    }
    $routes = require ECHOO_BACKEND . '/routes.php';
    $route = $routes[$action] ?? null;
    if ($route === null) {
        throw new EchooHttpException(404, 'Unknown action.');
    }

    // 2. Right method? (A GET must never change data.)
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== $route['method']) {
        header('Allow: ' . $route['method']);
        throw new EchooHttpException(405, 'Method not allowed.');
    }

    echoo_start_session();

    // 3. POST → read JSON and check the CSRF token BEFORE touching anything.
    if ($method === 'POST') {
        $input = echoo_read_json_body();
        echoo_require_csrf();
    } else {
        $input = $_GET;
    }

    // 4 + 5. Who is this, and may they do it?
    $user = echoo_current_user();
    $role = $user['role'] ?? null;
    if (!echoo_role_allows($role, (string)$route['audience'])) {
        if ($user === null) {
            throw new EchooHttpException(401, 'Log in to continue.');
        }
        throw new EchooHttpException(403, $route['audience'] === 'seller'
            ? 'Switch to a seller account to manage listings.'
            : 'You do not have permission to do that.');
    }

    // 6. Do the work.
    $handler = (string)$route['handler'];
    $result = $handler($input, $user);

    // 7. Answer. Login/logout/role changes alter the user, so reload it.
    $payload = ['ok' => true];
    if (isset($result['message'])) {
        $payload['message'] = $result['message'];
    }
    if (array_key_exists('data', $result)) {
        $payload['data'] = $result['data'];
    }
    if (($result['state'] ?? true) !== false) {
        $payload['state'] = echoo_build_state(echoo_current_user(true));
    }
    echoo_send_json(200, $payload);

} catch (EchooValidationException $e) {
    // 422: the form needs fixing — show the messages under the fields,
    // in the visitor's language (the texts are the dictionary keys).
    $errors = array_map(static fn(string $message): string => echoo_t($message), $e->errors());
    echoo_send_json(422, ['ok' => false, 'error' => echoo_t($e->getMessage()), 'errors' => $errors]);
} catch (EchooPaymentException $e) {
    // 402: the demo card was declined. Log WHY (metadata only — never the
    // card number), and tell the checkout page which field to highlight.
    echoo_log_error($e, 'payment-' . $e->reason());
    echoo_send_json(402, ['ok' => false, 'error' => echoo_t($e->getMessage()), 'code' => $e->reason(),
        'errors' => ['cardNumber' => echoo_t($e->getMessage())]]);
} catch (EchooHttpException $e) {
    // Planned errors (401, 403, 404, 405, 409, 413, 415, 429, 503).
    $status = $e->status();
    $body = ['ok' => false, 'error' => echoo_t($e->getMessage())];
    if ($status === 401 || $status === 403) {
        // Give the page a fresh token/state so it can recover (e.g. after a timeout).
        try {
            $body['state'] = echoo_build_state(echoo_current_user(true));
        } catch (Throwable) {
            // state is optional here
        }
    }
    echoo_send_json($status, $body);
} catch (PDOException $e) {
    // Database problem: log metadata only, never show SQL to the user.
    echoo_log_error($e, 'api-' . ($action ?? 'unknown'));
    echoo_send_json(500, ['ok' => false, 'error' => echoo_t('The database could not complete that request. Please try again.')]);
} catch (Throwable $e) {
    echoo_log_error($e, 'api-' . ($action ?? 'unknown'));
    echoo_send_json(500, ['ok' => false, 'error' => echoo_t('Something went wrong on the server. Please try again.')]);
}
