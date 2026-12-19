<?php
/**
 * =====================================================================
 * ECHOO · api/install.php — one-click installer page (localhost only)
 * ---------------------------------------------------------------------
 * WHAT:  A small page with an "Install Echoo" button that runs
 *        backend/install.php → echoo_install().
 * WHY:   Convenience on XAMPP: no command line needed the first time.
 *        Locked down so it cannot be abused:
 *          * only answers requests from this computer (127.0.0.1 / ::1)
 *          * only installs when the database is NOT installed yet
 *            (resetting data is possible only from the command line)
 *          * needs a POST with a one-time token (Java 8 CSRF idea)
 * COURSE: Java 8 (POST + token, session), Java 10 (try/catch, friendly
 *        error, details only in the log), Java 12 (403 outside localhost;
 *        never leave an installer open on real hosting — delete this file
 *        after deploying).
 * CONNECTS TO: backend/install.php. Open: http://localhost/Echoo/api/install.php
 * =====================================================================
 */
declare(strict_types=1);

require dirname(__DIR__) . '/backend/install.php';

header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');

$remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
if (!in_array($remote, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('The installer only runs on the local computer.');
}

/** Is the database already installed? */
function echoo_is_installed(): bool
{
    try {
        $count = (int)echoo_db()->query("SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema = DATABASE() AND table_name = 'users'")->fetchColumn();
        return $count === 1 && (int)echoo_db()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
    } catch (Throwable) {
        return false;
    }
}

session_name('ECHOO_INSTALL');
session_start();
$_SESSION['install_token'] ??= bin2hex(random_bytes(16));

$installed = echoo_is_installed();
$steps = [];
$error = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !$installed) {
    if (!hash_equals($_SESSION['install_token'], (string)($_POST['token'] ?? ''))) {
        http_response_code(403);
        $error = 'The form expired. Reload the page and try again.';
    } else {
        try {
            $steps = echoo_install(false);
            $installed = true;
        } catch (Throwable $e) {
            echoo_log_error($e, 'install-web');
            http_response_code(500);
            $error = $e instanceof PDOException
                ? 'MySQL refused the connection or a statement. Is MySQL started in XAMPP? Check backend/config.php.'
                : $e->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Install Echoo</title>
  <style>
    body{font-family:system-ui,sans-serif;background:#F9F6EF;color:#23201b;max-width:640px;margin:48px auto;padding:0 20px;line-height:1.55}
    .card{background:#fff;border:1px solid #e6dfd2;border-radius:14px;padding:24px 28px}
    button,a.btn{background:#2f4a3a;color:#fff;border:0;border-radius:999px;padding:10px 22px;font-size:15px;cursor:pointer;text-decoration:none;display:inline-block}
    li{margin:4px 0} .err{color:#9b2c2c} code{background:#f1ece2;padding:1px 6px;border-radius:6px}
  </style>
</head>
<body>
  <div class="card">
    <h1>Echoo installer</h1>
    <?php if ($error !== null): ?>
      <p class="err" role="alert"><?= echoo_h($error) ?></p>
    <?php endif; ?>

    <?php if ($steps): ?>
      <ul><?php foreach ($steps as $step): ?><li>✓ <?= echoo_h($step) ?></li><?php endforeach; ?></ul>
      <p><a class="btn" href="../">Open Echoo →</a></p>
    <?php elseif ($installed): ?>
      <p>Echoo is already installed. To start over with fresh demo data, run in a terminal:</p>
      <p><code>C:\xampp\php\php.exe backend\install.php --reset</code></p>
      <p><a class="btn" href="../">Open Echoo →</a></p>
    <?php else: ?>
      <p>This creates the <code>echoo</code> MySQL database, its tables, stored procedures and triggers,
         loads the demo books and students, and creates the private encryption key.</p>
      <p>Make sure <b>Apache</b> and <b>MySQL</b> are started in the XAMPP Control Panel.</p>
      <form method="post">
        <input type="hidden" name="token" value="<?= echoo_h($_SESSION['install_token']) ?>">
        <button type="submit">Install Echoo</button>
      </form>
    <?php endif; ?>
  </div>
</body>
</html>
