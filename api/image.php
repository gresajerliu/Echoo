<?php
/**
 * =====================================================================
 * ECHOO · api/image.php — shows an uploaded book or profile photo
 * ---------------------------------------------------------------------
 * WHAT:  api/image.php?f=<random-name>.jpg  →  sends that photo from the
 *        private folder backend/storage/uploads with the right type.
 * WHY:   Uploaded files are stored OUTSIDE the public folders (Java 4:
 *        "awd-private/uploads"), so a visitor can never request a file
 *        directly or run something that was uploaded. This small script
 *        is the only way out, and it only serves names that look exactly
 *        like the random names files.php creates (no "../" tricks).
 * COURSE: Java 4 (private upload folder, random names), Java 12 (status
 *        codes 200/304/404, nosniff and cache headers).
 * CONNECTS TO: lib/files.php → echoo_image_url() builds these URLs;
 *        views.js shows them in <img src="...">.
 * =====================================================================
 */
declare(strict_types=1);

require dirname(__DIR__) . '/backend/bootstrap.php';

$name = (string)($_GET['f'] ?? '');
$path = echoo_storage_path('uploads') . DIRECTORY_SEPARATOR . $name;

if (!echoo_valid_upload_name($name) || !is_file($path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    exit('Photo not found.');
}

$types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
$ext = pathinfo($name, PATHINFO_EXTENSION);
$etag = '"' . substr($name, 0, 32) . '"';

// File names are random and never reused, so the browser may cache forever.
header('Cache-Control: public, max-age=31536000, immutable');
header('ETag: ' . $etag);
header('X-Content-Type-Options: nosniff');
if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
    http_response_code(304); // Not Modified — the browser already has it
    exit;
}
header('Content-Type: ' . $types[$ext]);
header('Content-Length: ' . (string)filesize($path));
readfile($path);
