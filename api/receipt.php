<?php
/**
 * =====================================================================
 * ECHOO · api/receipt.php — download the receipt of an order
 * ---------------------------------------------------------------------
 * WHAT:  api/receipt.php?ref=ECH-7KQ2M9XA  →  sends the PDF receipt of the
 *        order (backend/storage/receipts/ECH-7KQ2M9XA.pdf) as a download.
 *        The file is re-written first, so it always shows the order's
 *        CURRENT status (paid → completed / cancelled) in the viewer's language.
 * WHY:   Receipts contain the buyer's name and the delivery address, so
 *        they live in the PRIVATE storage folder. This script is the only
 *        way to read one, and it checks first that the logged-in user is
 *        the buyer, the seller or an admin. Everyone else gets 404 (not
 *        403), so nobody can even find out which references exist.
 * COURSE: Java 2 (File Open → Read → Close: fopen 'rb', fread in a
 *        while (!feof()) loop, fclose in finally), Java 4 (the PDF is
 *        written with fopen/fwrite into a private folder), Java 8 (session
 *        check before any output), Java 10/12 (status codes + nosniff).
 * CONNECTS TO: lib/files.php → echoo_write_receipt() / echoo_receipt_path(),
 *        views.js → the "Download receipt" links on the orders pages.
 * =====================================================================
 */
declare(strict_types=1);

require dirname(__DIR__) . '/backend/bootstrap.php';

/** Plain-text error answer. */
function echoo_receipt_fail(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    exit(echoo_t($message));
}

try {
    echoo_start_session();
    $user = echoo_current_user();
    if ($user === null) {
        echoo_receipt_fail(401, 'Log in to continue.');
    }

    $reference = strtoupper((string)($_GET['ref'] ?? ''));
    $order = preg_match('/^ECH-[A-Z0-9]{8}$/', $reference) ? echoo_get_order_by_reference($reference) : null;
    $allowed = $order !== null && (
        $user['role'] === 'admin' || $order['buyer_id'] === $user['id'] || $order['seller_id'] === $user['id']
    );
    if (!$allowed) {
        echoo_receipt_fail(404, 'That order no longer exists.');
    }

    // Java 4: (re)write the PDF with the order's current status, in the
    // language of whoever downloads it.
    $seller = $order['seller_id'] ? echoo_find_user_by_id((string)$order['seller_id']) : null;
    $path = echoo_write_receipt(echoo_order_to_json($order), (string)($seller['name'] ?? 'Echoo student'));

    // Java 2: open the file, read it piece by piece, close it.
    $handle = @fopen($path, 'rb');
    if ($handle === false) {
        echoo_receipt_fail(500, 'Something went wrong on the server. Please try again.');
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="echoo-receipt-' . $reference . '.pdf"');
    header('Content-Length: ' . (string)filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    try {
        while (!feof($handle)) {
            $chunk = fread($handle, 8192);
            if ($chunk === false) {
                break;
            }
            echo $chunk;
        }
    } finally {
        fclose($handle);
    }
} catch (Throwable $e) {
    echoo_log_error($e, 'receipt');
    if (!headers_sent()) {
        echoo_receipt_fail(500, 'Something went wrong on the server. Please try again.');
    }
}
