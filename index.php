<?php
/**
 * =====================================================================
 * ECHOO · index.php — the page every visitor opens
 * ---------------------------------------------------------------------
 * WHAT:  1. Loads the backend and starts the PHP session (so a logged-in
 *           student, or a valid remember-me cookie, is recognised at once).
 *        2. Builds the marketplace state in PHP (books, users, the
 *           student's favorites and orders…) — the same object
 *           api/index.php?action=state returns.
 *        3. Assembles the HTML from components with require, exactly like
 *           the course pages did with components/header.php + footer.php:
 *              components/head.php             <head>, fonts, CSS
 *              components/noscript-catalog.php book list for no-JavaScript
 *              components/footer.php           toasts, embedded state, main.js
 * WHY:   The FIRST screen now comes from PHP: no extra request is needed
 *        before anything is shown, and the PHP-printed catalog works even
 *        with JavaScript switched off. After that, main.js takes over and
 *        talks to api/index.php for every click.
 * COURSE: Java 2 (include / require of reusable components, a $title
 *        variable set before the header is included), Java 8 (session
 *        started before any HTML is sent), Java 10 (try/catch: if MySQL is
 *        down the page still opens and main.js shows the setup help),
 *        Java 12 (no-store cache header — the page contains personal data).
 * CONNECTS TO: backend/bootstrap.php, backend/lib/auth.php,
 *        backend/lib/repository.php → echoo_build_state(),
 *        components/*.php, assets/js/store.js → readInitialState().
 * =====================================================================
 */
declare(strict_types=1);

require __DIR__ . '/backend/bootstrap.php';
define('ECHOO_PAGE', true); // components refuse to run unless included from a page

$initialState = null;
try {
    echoo_start_session();                                   // must happen before any output
    $initialState = echoo_build_state(echoo_current_user());
} catch (Throwable $e) {
    // Not installed yet / MySQL stopped: log it, render the page anyway.
    echoo_log_error($e, 'index');
}

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store'); // the embedded state is personal (orders, favorites)

$pageTitle = 'Echoo — ' . echoo_t('Every book has another story');
$catalog = $initialState === null ? [] : array_values(array_filter(
    $initialState['books'],
    static fn(array $book): bool => $book['status'] !== 'Sold'
));

require __DIR__ . '/components/head.php';
require __DIR__ . '/components/noscript-catalog.php';
?>
  <div id="app" aria-live="polite"></div>
<?php require __DIR__ . '/components/footer.php'; ?>
