<?php
/**
 * =====================================================================
 * ECHOO · api/health.php — "is Echoo working?" check
 * ---------------------------------------------------------------------
 * WHAT:  Answers {"status":"ok","database":"ok","installed":true} with
 *        HTTP 200 when everything works, or HTTP 503 when the database is
 *        down or the installer has not been run yet.
 * WHY:   A quick, safe check for you (open it in the browser), for the
 *        frontend (it explains what to do when the backend is not ready)
 *        and for a hosting provider's uptime monitor. It never shows the
 *        PHP version, paths, or credentials.
 * COURSE: Java 12 (hosting-demo/public/shendeti.php health check,
 *        200 vs 503, Cache-Control: no-store).
 * CONNECTS TO: lib/db.php; assets/js/main.js calls it when the API fails.
 *        URL: http://localhost/Echoo/api/health.php
 * =====================================================================
 */
declare(strict_types=1);

require dirname(__DIR__) . '/backend/bootstrap.php';

$database = 'unavailable';
$installed = false;
try {
    $db = echoo_db();
    $database = 'ok';
    $installed = (int)$db->query("SELECT COUNT(*) FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_name IN ('users','books','audit_books')")->fetchColumn() === 3;
} catch (Throwable $e) {
    echoo_log_error($e, 'health');
}
$keyReady = is_file(echoo_key_path());

$ok = $database === 'ok' && $installed && $keyReady;
echoo_send_json($ok ? 200 : 503, [
    'status'    => $ok ? 'ok' : 'setup-needed',
    'database'  => $database,
    'installed' => $installed && $keyReady,
]);
