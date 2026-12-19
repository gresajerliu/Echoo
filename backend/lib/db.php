<?php
/**
 * =====================================================================
 * ECHOO · backend/lib/db.php — the PDO connection to MySQL
 * ---------------------------------------------------------------------
 * WHAT:  Opens ONE PDO connection to the `echoo` database per request and
 *        hands the same object to every function that needs it.
 * WHY:   PDO with prepared statements is what protects Echoo from SQL
 *        injection: values are sent separately from the SQL text, so a
 *        title like  ' OR 1=1 --  is stored as plain text, never run.
 *        ATTR_EMULATE_PREPARES=false makes MySQL itself do the separation.
 * COURSE: Java 5 (awd-private/pdo.php: DSN with charset=utf8mb4,
 *        ERRMODE_EXCEPTION, FETCH_ASSOC, EMULATE_PREPARES false),
 *        Java 8 (krahasimi-sqli.php: prepared statements vs. string SQL).
 * CONNECTS TO: config.php ('db'), repository.php, auth.php, actions.php,
 *        install.php (echoo_db_server() connects before the DB exists),
 *        api/health.php (database check).
 * =====================================================================
 */
declare(strict_types=1);

/** PDO options shared by both connection functions below. */
function echoo_pdo_options(): array
{
    return [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // errors throw PDOException
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // rows as ['column' => value]
        PDO::ATTR_EMULATE_PREPARES   => false,                  // real prepared statements
    ];
}

/** The shared connection to the echoo database. */
function echoo_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = echoo_config()['db'];
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int)$c['port'], $c['name']);
    try {
        $pdo = new PDO($dsn, (string)$c['user'], (string)$c['pass'], echoo_pdo_options());
        // Store and compare times in UTC; PHP converts for display (Java 3).
        $pdo->exec("SET time_zone = '+00:00'");
    } catch (PDOException $e) {
        // Log only metadata; the PDO message can contain the host/user name.
        echoo_log_error($e, 'db-connect');
        throw new EchooHttpException(503, 'The Echoo database is not reachable. Start MySQL in XAMPP and run the installer.');
    }
    return $pdo;
}

/** Connection WITHOUT a database name — only the installer uses it. */
function echoo_db_server(): PDO
{
    $c = echoo_config()['db'];
    $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $c['host'], (int)$c['port']);
    return new PDO($dsn, (string)$c['user'], (string)$c['pass'], echoo_pdo_options());
}

/**
 * Runs a stored procedure and returns all its rows. — Java 5
 * closeCursor() matters: a CALL can return extra result sets, and MySQL
 * refuses the next query until they are consumed.
 */
function echoo_call(string $procedure, array $params = []): array
{
    if (!preg_match('/^sp_[a-z_]+$/', $procedure)) {
        throw new InvalidArgumentException('Invalid procedure name.');
    }
    $placeholders = implode(', ', array_fill(0, count($params), '?'));
    $stmt = echoo_db()->prepare("CALL {$procedure}({$placeholders})");
    $stmt->execute(array_values($params));
    $rows = $stmt->fetchAll();
    $stmt->closeCursor();
    return $rows;
}
