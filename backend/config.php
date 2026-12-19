<?php
/**
 * =====================================================================
 * ECHOO · backend/config.php — all settings in one place
 * ---------------------------------------------------------------------
 * WHAT:  Returns an array with the database connection, session lengths,
 *        the environment name and where private files are stored.
 * WHY:   Settings live in ONE private file, so moving from XAMPP to real
 *        hosting means editing this file only — not hunting through code.
 * COURSE: Java 5 (pdo.php: host, port, database, user, password),
 *        Java 12 (private/config.php + environment development/production,
 *        release checks in deploy-tools.php).
 * CONNECTS TO:
 *        * backend/bootstrap.php loads it and stores it in echoo_config().
 *        * backend/lib/db.php reads 'db'.
 *        * backend/lib/auth.php reads 'session'.
 *        * backend/install.php reads 'db' and 'demo_password'.
 *
 * LOCAL OVERRIDES: create backend/config.local.php that returns only the
 * keys you want to change, e.g.  <?php return ['db' => ['pass' => 'x']];
 * It is merged on top of this file, so this one can stay untouched.
 *
 * SECURITY (same warning as Java 5): root with an empty password is ONLY
 * acceptable on your own XAMPP. On a real host create a MySQL user with a
 * strong password and set 'environment' => 'production'.
 * =====================================================================
 */
declare(strict_types=1);

return [
    'app_name'    => 'Echoo',

    // development | staging | production  (Java 12 release check)
    'environment' => getenv('ECHOO_ENV') ?: 'development',

    // Kosovo / Albania local time for "joined" and "listed" dates (Java 3).
    'timezone'    => 'Europe/Belgrade',

    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'echoo',
        'user' => 'root',
        'pass' => '',
    ],

    'session' => [
        'name'          => 'ECHOOSESSID',
        'idle_seconds'  => 1800,   // 30 min without activity → logged out (Java 8)
        'remember_days' => 30,     // "Remember me" cookie lifetime (Java 7)
    ],

    // Password given to the three demo accounts by install.php. It is hashed
    // with password_hash() before it reaches the database (Java 8).
    'demo_password' => 'echoo123',

    // Private storage: AES key, uploaded photos, error log (Java 4, 7, 10).
    'storage_dir' => __DIR__ . DIRECTORY_SEPARATOR . 'storage',

    // Release checklist values used by tests/qa.php (Java 12).
    'release' => [
        'https'                          => false,
        'display_errors'                 => false,
        'private_config_outside_webroot' => false, // true once backend/ is moved out of htdocs
        'backup_verified'                => false,
    ],
];
