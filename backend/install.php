<?php
/**
 * =====================================================================
 * ECHOO · backend/install.php — sets up the database in one step
 * ---------------------------------------------------------------------
 * WHAT:  1. Creates the `echoo` database and imports, in order:
 *              sql/01-schema.sql, 02-procedures.sql, 03-triggers-audit.sql
 *        2. If the database is empty, loads the demo catalog from
 *           data/seed.json (the same books/students as the old data.js),
 *           giving each demo account a password_hash() of 'echoo123'.
 *        3. Creates the AES-256 key that encrypts the buyers' contact
 *           details in orders (once, never overwritten).
 *        4. Creates the private storage folders (uploads, logs, keys,
 *           receipts).
 *        5. Upgrades an older database: buyer / seller accounts become user
 *           accounts, and missing demo users are added.
 *        Running it again is safe: it never deletes data unless you pass
 *        --reset (CLI only), which drops and rebuilds the demo database.
 * WHY:   Instead of importing five SQL files by hand in phpMyAdmin and
 *        running separate CLI scripts (Java 5, 6, 7, 8 each had one), a
 *        single command sets everything up the same way every time.
 * COURSE: Java 2 (reading a data file: seed.json), Java 5 (importing SQL
 *        files in order), Java 6 (triggers), Java 7 (gjenero-celes.php:
 *        key created once, never overwritten), Java 8 (krijo-perdorues.php:
 *        users created with password_hash, no hashes written in SQL).
 * HOW TO RUN (Windows / XAMPP, Apache + MySQL started):
 *        C:\xampp\php\php.exe C:\Users\Public.ASUS\Echoo\backend\install.php
 *        …or open http://localhost/Echoo/api/install.php (localhost only).
 *        Start over with demo data:   ...\install.php --reset
 *        Only step 5 (live server):   ...\install.php --upgrade
 * CONNECTS TO: config.php (db, demo_password), lib/db.php, lib/crypto.php,
 *        lib/files.php, api/install.php (web button).
 * =====================================================================
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

/**
 * Splits a .sql file into single statements. Comment lines (starting with
 * --) are removed first, then the text is cut at every ";" at a line end.
 * This works because, as in the course, every procedure and trigger is a
 * single statement — no DELIMITER blocks.
 */
function echoo_sql_statements(string $file): array
{
    $sql = file_get_contents($file);
    if ($sql === false) {
        throw new RuntimeException('Cannot read ' . basename($file));
    }
    $lines = array_filter(
        preg_split('/\R/', $sql) ?: [],
        static fn(string $line): bool => !str_starts_with(ltrim($line), '--')
    );
    $parts = preg_split('/;\s*(?:\R|$)/', implode("\n", $lines)) ?: [];
    return array_values(array_filter(array_map('trim', $parts), static fn(string $s): bool => $s !== ''));
}

/**
 * Runs the whole installation. Returns a list of human-readable steps.
 * $reset = true drops the database first (all data is lost).
 */
function echoo_install(bool $reset = false): array
{
    $log = [];
    $config = echoo_config();
    $dbName = (string)$config['db']['name'];
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $dbName)) {
        throw new RuntimeException('Database name may contain only letters, digits and _.');
    }

    // Private folders (Java 4).
    foreach (['uploads', 'logs', 'keys', 'receipts'] as $folder) {
        if (!echoo_ensure_dir(echoo_storage_path($folder))) {
            throw new RuntimeException("Could not create storage/{$folder}.");
        }
    }
    $log[] = 'Private folders ready: backend/storage/uploads, logs, keys, receipts';

    $server = echoo_db_server();
    if ($reset) {
        $server->exec("DROP DATABASE IF EXISTS `{$dbName}`");
        $log[] = "Database `{$dbName}` dropped (--reset)";
        // Old photos belong to the old data — clear them too.
        foreach (glob(echoo_storage_path('uploads') . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            if (echoo_valid_upload_name(basename($file))) {
                @unlink($file);
            }
        }
    }

    // SQL files in order (Java 5 → 6). The files say "USE echoo"; if you
    // renamed the database in config.php we swap the name in.
    foreach (['01-schema.sql', '02-procedures.sql', '03-triggers-audit.sql'] as $file) {
        foreach (echoo_sql_statements(__DIR__ . '/sql/' . $file) as $statement) {
            $statement = preg_replace('/\b(DATABASE IF NOT EXISTS|USE)\s+echoo\b/i', '$1 `' . $dbName . '`', $statement);
            $server->exec($statement);
        }
        $log[] = "Imported sql/{$file}";
    }

    // Encryption key (Java 7) — before the seed, because order contacts are encrypted.
    $log[] = echoo_generate_key() ? 'Created AES-256 key: backend/storage/keys/echoo-aes.key'
                                  : 'AES key already exists (kept, never overwritten)';

    $db = echoo_db();
    $users = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($users === 0) {
        $log = array_merge($log, echoo_seed($db, (string)$config['demo_password']));
    } else {
        $log[] = "Database already has {$users} users — demo data not loaded again";
        $log[] = echoo_upgrade_accounts($db, (string)$config['demo_password']);
    }
    return $log;
}

/**
 * Brings the accounts of an existing database up to date:
 *   1. separate 'buyer' / 'seller' accounts become 'user' accounts (the
 *      ENUM is widened, the rows are changed, then it is narrowed again);
 *   2. demo users from data/seed.json that don't exist yet are added.
 * Nothing is deleted, existing accounts keep their name, password and
 * books, and running it again changes nothing.
 */
function echoo_upgrade_accounts(PDO $db, string $demoPassword): string
{
    $db->exec("ALTER TABLE users MODIFY role ENUM('buyer','seller','student','user','admin') NOT NULL DEFAULT 'user'");
    $changed = (int)$db->exec("UPDATE users SET role = 'user' WHERE role IN ('buyer','seller','student')");
    $db->exec("ALTER TABLE users MODIFY role ENUM('user','admin') NOT NULL DEFAULT 'user'");

    $seed = json_decode((string)file_get_contents(__DIR__ . '/data/seed.json'), true, 32, JSON_THROW_ON_ERROR);
    $exists = $db->prepare('SELECT COUNT(*) FROM users WHERE id = :id OR email = :email');
    $added = 0;
    foreach ($seed['users'] as $u) {
        $exists->execute(['id' => $u['id'], 'email' => $u['email']]);
        if ($u['role'] !== 'user' || (int)$exists->fetchColumn() > 0) {
            continue;                                   // never adds an admin
        }
        echoo_insert_seed_user($db, $u, password_hash($demoPassword, PASSWORD_DEFAULT));
        $added++;
    }
    return "Accounts up to date: {$changed} changed to user accounts, {$added} demo user(s) added";
}

/** One account from data/seed.json (used by the seed and the upgrade). */
function echoo_insert_seed_user(PDO $db, array $u, string $hash): void
{
    $db->prepare(
        'INSERT INTO users (id, name, email, password_hash, role, university, faculty, program, bio, initials, color, joined)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$u['id'], $u['name'], $u['email'], $hash, $u['role'], $u['university'],
        $u['faculty'], $u['program'], $u['bio'], $u['initials'], $u['color'], $u['joined']]);
}

/** Loads data/seed.json into the empty database inside one transaction. */
function echoo_seed(PDO $db, string $demoPassword): array
{
    $seed = json_decode((string)file_get_contents(__DIR__ . '/data/seed.json'), true, 32, JSON_THROW_ON_ERROR);
    $hash = password_hash($demoPassword, PASSWORD_DEFAULT); // same hash for every demo account

    $db->beginTransaction();
    try {
        $stmt = $db->prepare('INSERT INTO categories (id, name, icon, sort_order) VALUES (?, ?, ?, ?)');
        foreach ($seed['categories'] as $i => $c) {
            $stmt->execute([$c['id'], $c['name'], $c['icon'], $i + 1]);
        }

        foreach ($seed['users'] as $u) {
            echoo_insert_seed_user($db, $u, $hash);
        }

        $stmt = $db->prepare(
            'INSERT INTO books (id, seller_id, title, author, isbn, category_id, description, price, original_price,
                book_condition, status, university, faculty, program, course, level, listed_on, cover, featured)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($seed['books'] as $b) {
            $stmt->execute([$b['id'], $b['sellerId'], $b['title'], $b['author'], $b['isbn'], $b['category'],
                $b['description'], $b['price'], $b['originalPrice'], $b['condition'], $b['status'],
                $b['university'], $b['faculty'], $b['program'], $b['course'], $b['level'] ?? null,
                $b['date'], $b['cover'], $b['featured'] ? 1 : 0]);
        }
        // trg_books_ai_university put the demo books' universities on the list
        // as "new"; they are the starting list, so they count as checked.
        $db->exec('UPDATE universities SET reviewed = 1, added_by = NULL');

        // Demo orders. Title and price are copied from the book (like order.create);
        // the contact details are encrypted (Java 7). trg_orders_ai runs too.
        $books = array_column($seed['books'], null, 'id');
        $stmt = $db->prepare(
            'INSERT INTO orders (id, reference, book_id, buyer_id, seller_id, book_title, book_price, shipping_fee, total,
                payment_method, card_brand, card_last4, fulfillment, pickup_point, contact_encrypted, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($seed['orders'] ?? [] as $o) {
            $book = $books[$o['bookId']];
            $stmt->execute([$o['id'], $o['reference'], $o['bookId'], $o['buyerId'], $o['sellerId'], $book['title'],
                $book['price'], $book['price'], $o['method'], $o['cardBrand'], $o['cardLast4'], $o['fulfillment'],
                $o['pickupPoint'], echoo_encrypt(json_encode($o['contact'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
                $o['status'], echoo_iso_to_mysql($o['time'])]);
        }

        $fav = $db->prepare('INSERT INTO favorites (user_id, book_id) VALUES (?, ?)');
        foreach ($seed['favorites'] as $userId => $bookIds) {
            foreach ($bookIds as $bookId) {
                $fav->execute([$userId, $bookId]);
            }
        }
        $view = $db->prepare('INSERT INTO book_views (user_id, book_id, viewed_at) VALUES (?, ?, ?)');
        foreach ($seed['viewed'] as $userId => $bookIds) {
            foreach (array_values($bookIds) as $i => $bookId) {
                // Older entries get older times so the order is kept.
                $view->execute([$userId, $bookId, gmdate('Y-m-d H:i:s', time() - $i * 60)]);
            }
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
    return [
        sprintf('Loaded demo data: %d subjects, %d students, %d books, %d order(s) (contact details encrypted)',
            count($seed['categories']), count($seed['users']), count($seed['books']), count($seed['orders'] ?? [])),
        "Demo logins: leon@, arta@ and dion@student.echoo (users 1-3), admin@echoo.test (admin) — password: {$demoPassword}",
    ];
}

// ---- Command line entry point ------------------------------------------
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $reset = in_array('--reset', $argv, true);
    try {
        if (in_array('--upgrade', $argv, true)) {
            echo '✓ ', echoo_upgrade_accounts(echoo_db(), (string)echoo_config()['demo_password']), PHP_EOL;
            exit(0);
        }
        foreach (echoo_install($reset) as $step) {
            echo '✓ ', $step, PHP_EOL;
        }
        echo PHP_EOL, 'Echoo is ready → http://localhost/Echoo/', PHP_EOL;
    } catch (Throwable $e) {
        echoo_log_error($e, 'install');
        fwrite(STDERR, '✗ Install failed: ' . ($e instanceof PDOException
            ? 'MySQL error ' . $e->getCode() . ' — is MySQL running in XAMPP, and are the details in backend/config.php right?'
            : $e->getMessage()) . PHP_EOL);
        exit(1);
    }
}
