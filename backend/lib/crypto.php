<?php
/**
 * =====================================================================
 * ECHOO · backend/lib/crypto.php — AES-256-GCM encryption for orders
 * ---------------------------------------------------------------------
 * WHAT:  Encrypts the buyer's contact details (name, email, phone,
 *        delivery address) of every order before it is saved in MySQL,
 *        and decrypts them only for the buyer and the seller of that order.
 *        Package format:  v1:base64( IV[12] | TAG[16] | CIPHERTEXT )
 * WHY:   Home addresses and phone numbers are private. If someone copies the
 *        database (a backup, phpMyAdmin access), they see only random
 *        text. GCM also DETECTS tampering: change one bit and decryption
 *        fails instead of returning wrong text (tamper-demo.php).
 *        This is NOT how passwords are protected — passwords are hashed
 *        with password_hash() in auth.php, because a password never needs
 *        to be read back.
 * COURSE: Java 7 (crypto.php: awd7_enkripto / awd7_dekripto, a fresh IV
 *        for every order, AAD, 32-byte key kept in a private file,
 *        gjenero-celes.php creates the key once with random_bytes).
 * CONNECTS TO:
 *        * actions.php → order.create calls echoo_encrypt().
 *        * repository.php → echoo_order_to_json() calls echoo_decrypt().
 *        * install.php calls echoo_generate_key() once.
 *        * The key file: backend/storage/keys/echoo-aes.key
 *          (never put it in Git, a ZIP or e-Learning).
 * =====================================================================
 */
declare(strict_types=1);

const ECHOO_AAD = 'ECHOO|orders|v1'; // authenticated but not secret (Java 7 AAD)

function echoo_key_path(): string
{
    return echoo_storage_path('keys') . DIRECTORY_SEPARATOR . 'echoo-aes.key';
}

/** Reads the 32-byte key (cached for the request). */
function echoo_key(): string
{
    static $key = null;
    if ($key !== null) {
        return $key;
    }
    $path = echoo_key_path();
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException('Encryption key is missing. Run the installer.');
    }
    $raw = file_get_contents($path);
    if ($raw === false || strlen($raw) !== 32) {
        throw new RuntimeException('Encryption key must be exactly 32 bytes.');
    }
    return $key = $raw;
}

/**
 * Creates the key file ONCE. fopen mode 'x' fails if the file already
 * exists, so an existing key is never overwritten (overwriting it would
 * make every stored order's contact details unreadable). — gjenero-celes.php, Java 7
 */
function echoo_generate_key(): bool
{
    $path = echoo_key_path();
    if (is_file($path)) {
        return false;
    }
    if (!echoo_ensure_dir(dirname($path))) {
        throw new RuntimeException('Key folder could not be created.');
    }
    $handle = @fopen($path, 'xb');
    if ($handle === false) {
        throw new RuntimeException('Key file could not be created.');
    }
    $written = fwrite($handle, random_bytes(32));
    fclose($handle);
    if ($written !== 32) {
        @unlink($path);
        throw new RuntimeException('Key file could not be written.');
    }
    @chmod($path, 0600);
    return true;
}

function echoo_encrypt(string $plain): string
{
    if (!extension_loaded('openssl')) {
        throw new RuntimeException('PHP OpenSSL extension is missing.');
    }
    $iv = random_bytes(12); // new IV for EVERY package — never reuse one with GCM
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', echoo_key(), OPENSSL_RAW_DATA, $iv, $tag, ECHOO_AAD, 16);
    if ($cipher === false || strlen($tag) !== 16) {
        throw new RuntimeException('Encryption failed.');
    }
    return 'v1:' . base64_encode($iv . $tag . $cipher);
}

function echoo_decrypt(string $package): string
{
    if (!str_starts_with($package, 'v1:')) {
        throw new RuntimeException('Unknown encryption version.');
    }
    $raw = base64_decode(substr($package, 3), true);
    if ($raw === false || strlen($raw) < 28) {
        throw new RuntimeException('Encrypted package is invalid.');
    }
    $plain = openssl_decrypt(
        substr($raw, 28),            // ciphertext
        'aes-256-gcm',
        echoo_key(),
        OPENSSL_RAW_DATA,
        substr($raw, 0, 12),         // IV
        substr($raw, 12, 16),        // TAG
        ECHOO_AAD
    );
    if ($plain === false) {
        throw new RuntimeException('Decryption failed: the data was changed or the key is wrong.');
    }
    return $plain;
}
