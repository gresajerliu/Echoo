<?php
/**
 * =====================================================================
 * ECHOO · backend/lib/files.php — reading text files and storing photos
 * ---------------------------------------------------------------------
 * WHAT:  1) Reads site notices from backend/data/notices.txt.
 *        2) Saves book photos and profile photos that the browser sends,
 *           after checking they really are images.
 *        3) Builds the public URL for a stored photo and deletes old ones.
 * WHY:   Photos used to be stored inside localStorage as huge text strings
 *        (a few photos could fill the browser's quota). Now they are real
 *        files on the server, shared with every visitor, and checked so
 *        nobody can upload a PHP script pretending to be a picture.
 * COURSE: Java 2 (reading .txt files line by line with file(), like
 *        lendet.txt / njoftime.txt),
 *        Java 4 (file write, mkdir, PHP file upload: size limit, allowed
 *        extensions, finfo REAL MIME check, random file name with
 *        random_bytes, private upload folder).
 * CONNECTS TO:
 *        * repository.php → echoo_read_notices() fills state.notices,
 *          shown in the bell menu by assets/js/main.js.
 *        * actions.php → book.save and profile.save call
 *          echoo_store_image_data_url().
 *        * api/image.php serves the stored files back to the browser.
 * NOTE:  The frontend shrinks each photo in the browser (canvas → JPEG)
 *        and sends it as a "data URL" inside JSON. Instead of $_FILES we
 *        decode that text — but the checks are the same ones as Java 4.
 * =====================================================================
 */
declare(strict_types=1);

/** Absolute path inside the private storage folder, e.g. storage/uploads. */
function echoo_storage_path(string $sub = ''): string
{
    $base = (string)(echoo_config()['storage_dir'] ?? (ECHOO_BACKEND . '/storage'));
    return $sub === '' ? $base : $base . DIRECTORY_SEPARATOR . $sub;
}

/** Creates a private folder if needed — awd4_dosja() from Java 4. */
function echoo_ensure_dir(string $path): bool
{
    return is_dir($path) || @mkdir($path, 0700, true) || is_dir($path);
}

/**
 * Reads backend/data/notices.txt into an array of lines. — Java 2
 * Empty lines are skipped; each line is trimmed and limited in length.
 * Missing file → empty list, not an error (Java 10: fail gracefully).
 */
function echoo_read_notices(): array
{
    $path = ECHOO_BACKEND . '/data/notices.txt';
    if (!is_file($path) || !is_readable($path)) {
        return [];
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return [];
    }
    $lines = array_map(static fn(string $line): string => mb_substr(trim($line), 0, 200), $lines);
    return array_values(array_filter($lines, static fn(string $line): bool => $line !== ''));
}

/** Allowed photo types: real MIME type → file extension (Java 4 whitelist). */
const ECHOO_IMAGE_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

/** Largest photo we accept after decoding: 3 MiB (the browser sends ~150 KB). */
const ECHOO_IMAGE_MAX_BYTES = 3 * 1024 * 1024;

/**
 * Turns "data:image/jpeg;base64,...." into a stored file and returns its
 * new random file name (e.g. "9f2c...e1.jpg").
 * Checks, in order — the same chain as upload.php in Java 4:
 *   1. it looks like a base64 data URL
 *   2. the decoded size is between 1 byte and the limit
 *   3. finfo reads the REAL type from the bytes (not from the name)
 *   4. the real type is in the whitelist
 *   5. getimagesizefromstring() can actually read it as a picture
 * Then it is written with a random name, so nobody can choose the name or
 * overwrite another student's photo.
 */
function echoo_store_image_data_url(string $dataUrl): string
{
    if (!preg_match('#^data:image/[a-z+.-]+;base64,([A-Za-z0-9+/=\r\n]+)$#', $dataUrl, $match)) {
        throw new EchooValidationException(['image' => 'One of the photos could not be read. Please choose it again.']);
    }
    $bytes = base64_decode($match[1], true);
    if ($bytes === false || $bytes === '' || strlen($bytes) > ECHOO_IMAGE_MAX_BYTES) {
        throw new EchooValidationException(['image' => 'Each photo must be smaller than 3 MB.']);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    if (!is_string($mime) || !isset(ECHOO_IMAGE_TYPES[$mime]) || @getimagesizefromstring($bytes) === false) {
        throw new EchooValidationException(['image' => 'Only JPG, PNG or WEBP photos can be uploaded.']);
    }
    $dir = echoo_storage_path('uploads');
    if (!echoo_ensure_dir($dir)) {
        throw new RuntimeException('Upload folder could not be created.');
    }
    $name = bin2hex(random_bytes(16)) . '.' . ECHOO_IMAGE_TYPES[$mime];
    if (file_put_contents($dir . DIRECTORY_SEPARATOR . $name, $bytes, LOCK_EX) === false) {
        throw new RuntimeException('Photo could not be saved.');
    }
    return $name;
}

/** A stored file name must look exactly like the ones we create. */
function echoo_valid_upload_name(string $name): bool
{
    return (bool)preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name);
}

/** URL the browser uses to show a stored photo (handled by api/image.php). */
function echoo_image_url(?string $name): string
{
    return ($name !== null && $name !== '') ? 'api/image.php?f=' . rawurlencode($name) : '';
}

/** Reverse of echoo_image_url(): "api/image.php?f=abc.jpg" → "abc.jpg" or null. */
function echoo_upload_name_from_url(string $url): ?string
{
    if (preg_match('#^api/image\.php\?f=([a-f0-9]{32}\.(?:jpg|png|webp))$#', $url, $m)) {
        return $m[1];
    }
    return null;
}

/** Deletes a stored photo (used when a photo, book or account is removed). */
function echoo_delete_upload(?string $name): void
{
    if ($name !== null && echoo_valid_upload_name($name)) {
        $path = echoo_storage_path('uploads') . DIRECTORY_SEPARATOR . $name;
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
