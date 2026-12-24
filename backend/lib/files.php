<?php
/**
 * =====================================================================
 * ECHOO · backend/lib/files.php — reading text files and storing photos
 * ---------------------------------------------------------------------
 * WHAT:  1) Reads site notices from backend/data/notices.txt (or the
 *           Albanian notices-sq.txt) line by line.
 *        2) Writes a PDF receipt for every order (storage/receipts), with
 *           a small built-in PDF writer (class EchooPdf, no library).
 *        3) Saves book photos and profile photos that the browser sends,
 *           after checking they really are images.
 *        4) Builds the public URL for a stored photo and deletes old ones.
 * WHY:   Photos used to be stored inside localStorage as huge text strings
 *        (a few photos could fill the browser's quota). Now they are real
 *        files on the server, shared with every visitor, and checked so
 *        nobody can upload a PHP script pretending to be a picture.
 * COURSE: Java 2 (fopen / fgets / feof / fclose — reading .txt files line
 *        by line, like lendet.txt / njoftime.txt),
 *        Java 4 (fopen 'wb' + fwrite PDF receipts, mkdir, PHP file upload: size limit, allowed
 *        extensions, finfo REAL MIME check, random file name with
 *        random_bytes, private upload folder).
 * CONNECTS TO:
 *        * repository.php → echoo_read_notices() fills state.notices,
 *          shown in the bell menu by assets/js/main.js.
 *        * actions.php → book.save and profile.save call
 *          echoo_store_image_data_url().
 *        * api/image.php serves the stored files back to the browser.
 *        * actions.php → order.create calls echoo_write_receipt();
 *          api/receipt.php rebuilds it and reads it back with fread().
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
 * Reads the site notices line by line — Java 2 (Open → Read → Close):
 *   fopen()  opens the file read-only ('r'),
 *   fgets()  reads ONE line per loop until feof() says the end is reached,
 *   fclose() always runs (finally), even if something in the loop fails.
 * Albanian visitors get data/notices-sq.txt, everyone else notices.txt.
 * Empty lines are skipped; each line is trimmed and limited in length.
 * Missing file → empty list, not an error (Java 10: fail gracefully).
 */
function echoo_read_notices(?string $lang = null): array
{
    $lang ??= echoo_lang();
    $path = ECHOO_BACKEND . '/data/' . ($lang === 'sq' ? 'notices-sq.txt' : 'notices.txt');
    if (!is_file($path) || !is_readable($path)) {
        return [];
    }
    $handle = @fopen($path, 'r');
    if ($handle === false) {
        return [];
    }
    $lines = [];
    try {
        while (!feof($handle) && count($lines) < 20) {
            $line = fgets($handle);
            if ($line === false) {
                break;
            }
            $line = mb_substr(trim($line), 0, 200);
            if ($line !== '') {
                $lines[] = $line;
            }
        }
    } finally {
        fclose($handle);
    }
    return $lines;
}

/* ----------------------------- receipts ------------------------------ */

/** Receipt file for an order reference, e.g. storage/receipts/ECH-7KQ2M9XA.pdf */
function echoo_receipt_path(string $reference): string
{
    if (!preg_match('/^ECH-[A-Z0-9]{8}$/', $reference)) {
        throw new InvalidArgumentException('Invalid order reference.');
    }
    return echoo_storage_path('receipts') . DIRECTORY_SEPARATOR . $reference . '.pdf';
}

/**
 * Writes the PDF receipt of an order — Java 4 (File Create/Write):
 *   fopen(..., 'wb')  creates the file (or empties an old one), in BINARY
 *                     mode, because a PDF counts its bytes exactly,
 *   flock()           stops two requests writing the same file at once,
 *   fwrite()          writes the bytes (and we check that all of them went),
 *   fclose()          closes it.
 * $order is the array from echoo_order_to_json() (contact already decrypted).
 * Card numbers never appear — only "Visa •••• 4242".
 */
function echoo_write_receipt(array $order, string $sellerName, ?string $lang = null): string
{
    $lang ??= echoo_lang();
    if (!echoo_ensure_dir(echoo_storage_path('receipts'))) {
        throw new RuntimeException('Receipt folder could not be created.');
    }
    $bytes = echoo_receipt_pdf($order, $sellerName, $lang);

    $path = echoo_receipt_path((string)$order['reference']);
    $handle = @fopen($path, 'wb');
    if ($handle === false) {
        throw new RuntimeException('Receipt could not be created.');
    }
    try {
        flock($handle, LOCK_EX);
        if (fwrite($handle, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Receipt could not be written.');
        }
        flock($handle, LOCK_UN);
    } finally {
        fclose($handle);
    }
    return $path;
}

/**
 * Lays out the receipt on one A5 page (420 × 595 pt), in the site's
 * "old library" style: cream paper, a double brass frame like a bookplate,
 * a crest, serif headings, and the amounts in a ruled table.
 * The text is in the buyer's (or viewer's) language: echoo_t + echoo_format_money.
 */
function echoo_receipt_pdf(array $order, string $sellerName, string $lang): string
{
    $t = static fn(string $text, array $vars = []): string => echoo_t($text, $vars, $lang);
    $money = static fn(float $amount): string => echoo_format_money($amount, $lang);
    $contact = $order['contact'] ?? [];
    $buyer = (string)($contact['name'] ?? '');

    $ink = '2B1F17'; $muted = '7A6A5A'; $brass = 'A8834A'; $rule = 'DCCDB4';
    $status = (string)$order['status'];
    [$tint, $tone] = [
        'Paid'      => ['E2EADF', '3E5B45'],
        'Completed' => ['DFE6EA', '3D5A6C'],
        'Pending'   => ['F2E7CF', '8A6424'],
        'Cancelled' => ['F1DFDB', '7A2E2A'],
    ][$status] ?? ['ECE4D6', $muted];

    $pdf = new EchooPdf(420, 595);
    $left = 44; $right = 376; $mid = 210;

    // Paper and a double brass frame.
    $pdf->rect(0, 0, 420, 595, 'F8F3EA');
    $pdf->rect(16, 16, 388, 563, null, $brass, 0.8);
    $pdf->rect(20, 20, 380, 555, null, $brass, 0.3);

    // Crest, name, title.
    $pdf->circle($mid, 56, 17, $brass, 0.8);
    $pdf->circle($mid, 56, 14, $brass, 0.3);
    $pdf->textCenter($mid, 63, 'E', 'serif-italic', 20, $ink);
    $pdf->textCenter($mid, 90, 'ECHOO', 'sans-bold', 8, $ink, 3.2);
    $pdf->textCenter($mid, 103, $t('Student book exchange'), 'serif-italic', 9.5, $muted);
    $pdf->textCenter($mid, 142, $t('Receipt'), 'serif', 30, $ink);
    $pdf->textCenter($mid, 159, $order['reference'] . '   ·   ' . echoo_format_datetime((string)$order['createdAt'], $lang), 'sans', 8.5, $muted, 0.3);

    // Status as a soft pill.
    $label = mb_strtoupper($t($status));
    $pillWidth = $pdf->width($label, 'sans-bold', 7.5, 1) + 24;
    $pdf->roundRect($mid - $pillWidth / 2, 169, $pillWidth, 17, 8.5, $tint);
    $pdf->textCenter($mid, 180.5, $label, 'sans-bold', 7.5, $tone, 1);
    $pdf->ornament($mid, 206, 150, $brass);

    // The book.
    $y = 232;
    $pdf->text($left, $y, mb_strtoupper($t('Book')), 'sans-bold', 7, $brass, 1.4);
    $y += 21;
    foreach ($pdf->wrap((string)$order['title'], 'serif-bold', 16, $right - $left, 2) as $line) {
        $pdf->text($left, $y, $line, 'serif-bold', 16, $ink);
        $y += 19;
    }
    $pdf->text($left, $y - 2, $t('Sold by {name}', ['name' => $sellerName]) . '   ·   ' . $t('Bought by {name}', ['name' => $buyer]), 'sans', 8.5, $muted);

    // Amounts.
    $y += 30;
    $pdf->text($left, $y, mb_strtoupper($t('Order summary')), 'sans-bold', 7, $brass, 1.4);
    $y += 6;
    foreach ([
        [$t('Book price'), $money((float)$order['price'])],
        [$t('Delivery fee'), (float)$order['shipping'] > 0 ? $money((float)$order['shipping']) : $t('Free')],
    ] as [$name, $value]) {
        $y += 19;
        $pdf->text($left, $y, $name, 'sans', 9.5, $ink);
        $pdf->textRight($right, $y, $value, 'sans', 9.5, $ink);
        $pdf->line($left, $y + 7, $right, $y + 7, $rule, 0.5);
    }
    $pdf->line($left, $y + 9.5, $right, $y + 9.5, $rule, 0.5);   // double rule above the total
    $y += 30;
    $pdf->text($left, $y, $t('Total'), 'serif', 14, $ink);
    $pdf->textRight($right, $y, $money((float)$order['total']), 'serif-bold', 16, $ink);

    // Payment and handover (long addresses wrap in the value column).
    $payment = $order['method'] === 'card'
        ? ($order['cardBrand'] ?: $t('Card')) . ' •••• ' . $order['cardLast4']
        : $t('Cash at pickup');
    $handover = $order['fulfillment'] === 'delivery'
        ? $t('Delivery') . ' — ' . trim(($contact['address'] ?? '') . ', ' . ($contact['postcode'] ?? '') . ' ' . ($contact['city'] ?? ''), ' ,')
        : $t('Pickup') . ' — ' . $t(ECHOO_PICKUP_POINTS[$order['pickupPoint']] ?? 'Agreed with the seller');
    $y += 34;
    $pdf->text($left, $y, mb_strtoupper($t('Details')), 'sans-bold', 7, $brass, 1.4);
    foreach ([[$t('Payment'), $payment], [$t('Handover'), $handover]] as [$name, $value]) {
        $y += 17;
        $pdf->text($left, $y, $name, 'sans', 9, $muted);
        foreach ($pdf->wrap($value, 'sans', 9, $right - 140, 2) as $i => $line) {
            $y += $i > 0 ? 12 : 0;
            $pdf->text(140, $y, $line, 'sans', 9, $ink);
        }
    }

    // Demo note and a thank-you line at the foot of the page (lower when the
    // title and the address both needed two lines).
    $note = max(494, $y + 22);
    $pdf->roundRect($left, $note, $right - $left, 26, 4, 'F1E6CC');
    $pdf->textCenter($mid, $note + 16.5, $t('This is a demo payment. No real money was charged.'), 'sans', 8.5, '7A5A22');
    $pdf->textCenter($mid, $note + 51, $t('Thank you for keeping good books in circulation.'), 'serif-italic', 11, $ink);
    $pdf->textCenter($mid, $note + 66, 'echoo   ·   ' . $t('Created {date}', ['date' => echoo_format_datetime(gmdate('Y-m-d\TH:i:s\Z'), $lang)]), 'sans', 7, $muted, 0.3);

    return $pdf->output('Echoo · ' . $t('Receipt') . ' ' . $order['reference']);
}

/**
 * A tiny one-page PDF writer — enough for a receipt, no library needed.
 * A PDF is a text file with numbered "objects" (catalog, page, fonts, the
 * drawing commands) and a table of their byte positions at the end; this
 * class writes exactly that. It uses the 14 fonts every PDF reader has
 * built in (Helvetica, Times), in Windows-1252 encoding, which covers
 * English and Albanian (ë, ç), "€", "—" and "•".
 * Positions are given from the TOP of the page (y grows downwards) and
 * converted, because PDF itself measures from the bottom.
 */
final class EchooPdf
{
    private const FONTS = [
        'sans'         => ['F1', 'Helvetica'],
        'sans-bold'    => ['F2', 'Helvetica-Bold'],
        'serif'        => ['F3', 'Times-Roman'],
        'serif-bold'   => ['F4', 'Times-Bold'],
        'serif-italic' => ['F5', 'Times-Italic'],
    ];

    /** Glyph widths (thousandths of the font size) of characters 32–126, from the fonts' AFM metrics. */
    private const WIDTHS = [
        'sans'         => '278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584',
        'sans-bold'    => '278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584',
        'serif'        => '250,333,408,500,500,833,778,180,333,333,500,564,250,333,250,278,500,500,500,500,500,500,500,500,500,500,278,278,564,564,564,444,921,722,667,667,722,611,556,722,722,333,389,722,611,889,722,722,556,722,667,556,611,722,722,944,722,722,611,333,278,333,469,500,333,444,500,444,500,444,333,500,500,278,278,500,278,778,500,500,500,500,333,389,278,500,500,722,500,500,444,480,200,480,541',
        'serif-bold'   => '250,333,555,500,500,1000,833,278,333,333,500,570,250,333,250,278,500,500,500,500,500,500,500,500,500,500,333,333,570,570,570,500,930,722,667,722,722,667,611,778,778,389,500,778,667,944,722,778,611,778,722,556,667,722,722,1000,722,722,667,333,278,333,581,500,333,500,556,444,556,444,333,500,556,278,333,556,278,833,556,500,556,556,444,389,333,556,500,722,500,500,444,394,220,394,520',
        'serif-italic' => '250,333,420,500,500,833,778,214,333,333,500,675,250,333,250,278,500,500,500,500,500,500,500,500,500,500,333,333,675,675,675,500,920,611,611,667,722,611,611,722,722,333,444,667,556,833,667,722,611,722,611,500,556,722,611,833,611,556,556,389,278,389,422,500,333,500,500,444,500,444,278,500,500,278,278,444,278,722,500,500,500,500,389,389,278,500,444,667,444,444,389,400,275,400,541',
    ];

    /** Widths of the Windows-1252 symbols above 127 that the receipt uses: € ‘ ’ “ ” • – — nbsp ·. */
    private const SYMBOLS = [
        'sans'         => [0x80 => 556, 0x85 => 1000, 0x91 => 222, 0x92 => 222, 0x93 => 333, 0x94 => 333, 0x95 => 350, 0x96 => 556, 0x97 => 1000, 0xA0 => 278, 0xB7 => 278],
        'sans-bold'    => [0x80 => 556, 0x85 => 1000, 0x91 => 278, 0x92 => 278, 0x93 => 500, 0x94 => 500, 0x95 => 350, 0x96 => 556, 0x97 => 1000, 0xA0 => 278, 0xB7 => 278],
        'serif'        => [0x80 => 500, 0x85 => 1000, 0x91 => 333, 0x92 => 333, 0x93 => 444, 0x94 => 444, 0x95 => 350, 0x96 => 500, 0x97 => 1000, 0xA0 => 250, 0xB7 => 250],
        'serif-bold'   => [0x80 => 500, 0x85 => 1000, 0x91 => 333, 0x92 => 333, 0x93 => 500, 0x94 => 500, 0x95 => 350, 0x96 => 500, 0x97 => 1000, 0xA0 => 250, 0xB7 => 250],
        'serif-italic' => [0x80 => 500, 0x85 => 1000, 0x91 => 333, 0x92 => 333, 0x93 => 556, 0x94 => 556, 0x95 => 350, 0x96 => 500, 0x97 => 889, 0xA0 => 250, 0xB7 => 250],
    ];

    /** Accented letters are as wide as their plain letter (ë = e, Ç = C). */
    private const ACCENTED = 'ÀÁÂÃÄÅÇÈÉÊËÌÍÎÏÑÒÓÔÕÖØÙÚÛÜÝàáâãäåçèéêëìíîïñòóôõöøùúûüýÿ';
    private const PLAIN    = 'AAAAAACEEEEIIIINOOOOOOUUUUYaaaaaaceeeeiiiinoooooouuuuyy';

    /** @var string[] drawing commands of the page */
    private array $ops = [];
    private static array $table = [];

    public function __construct(private readonly float $width, private readonly float $height)
    {
    }

    /** UTF-8 → Windows-1252 bytes, the encoding of the built-in fonts. Unknown characters become "?". */
    public static function encode(string $text): string
    {
        return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    }

    /** Width of a text in points (with optional extra space between letters). */
    public function width(string $text, string $font, float $size, float $spacing = 0): float
    {
        if (!isset(self::$table[$font])) {
            self::$table[$font] = array_map('intval', explode(',', self::WIDTHS[$font]));
        }
        $bytes = strtr(self::encode($text), self::encode(self::ACCENTED), self::PLAIN);
        $units = 0;
        $count = strlen($bytes);
        for ($i = 0; $i < $count; $i++) {
            $code = ord($bytes[$i]);
            $units += $code >= 32 && $code <= 126
                ? self::$table[$font][$code - 32]
                : (self::SYMBOLS[$font][$code] ?? 500);
        }
        return $units * $size / 1000 + max(0, $count - 1) * $spacing;
    }

    /** Splits a text into lines that fit $maxWidth (breaks at spaces); past $maxLines the last line ends in "…". */
    public function wrap(string $text, string $font, float $size, float $maxWidth, int $maxLines = 0): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            $try = $line === '' ? $word : $line . ' ' . $word;
            if ($line !== '' && $this->width($try, $font, $size) > $maxWidth) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        if ($maxLines > 0 && count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $last = $lines[$maxLines - 1];
            while ($last !== '' && $this->width($last . '…', $font, $size) > $maxWidth) {
                $last = mb_substr($last, 0, -1);
            }
            $lines[$maxLines - 1] = rtrim($last, ' ,;:—-') . '…';
        }
        return $lines ?: [''];
    }

    public function text(float $x, float $y, string $text, string $font, float $size, string $color, float $spacing = 0): void
    {
        [$name] = self::FONTS[$font];
        $this->ops[] = sprintf('BT /%s %.2F Tf %s rg %.2F Tc %.2F %.2F Td %s Tj ET',
            $name, $size, self::rgb($color), $spacing, $x, $this->height - $y, self::literal(self::encode($text)));
    }

    public function textRight(float $right, float $y, string $text, string $font, float $size, string $color, float $spacing = 0): void
    {
        $this->text($right - $this->width($text, $font, $size, $spacing), $y, $text, $font, $size, $color, $spacing);
    }

    public function textCenter(float $center, float $y, string $text, string $font, float $size, string $color, float $spacing = 0): void
    {
        $this->text($center - $this->width($text, $font, $size, $spacing) / 2, $y, $text, $font, $size, $color, $spacing);
    }

    /** Rectangle with a fill colour, a stroke colour, or both. */
    public function rect(float $x, float $y, float $w, float $h, ?string $fill, ?string $stroke = null, float $lineWidth = 1): void
    {
        $this->ops[] = sprintf('%s%s%.2F w %.2F %.2F %.2F %.2F re %s',
            $fill ? self::rgb($fill) . ' rg ' : '', $stroke ? self::rgb($stroke) . ' RG ' : '',
            $lineWidth, $x, $this->height - $y - $h, $w, $h, $fill && $stroke ? 'B' : ($fill ? 'f' : 'S'));
    }

    /** Filled rectangle with round corners (four Bézier quarter-circles). */
    public function roundRect(float $x, float $y, float $w, float $h, float $r, string $fill): void
    {
        $k = 0.5523 * $r;
        $top = $this->height - $y;
        $bottom = $top - $h;
        $this->ops[] = sprintf(
            '%s rg %.2F %.2F m %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c '
            . '%.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c f',
            self::rgb($fill),
            $x + $r, $top, $x + $w - $r, $top,
            $x + $w - $r + $k, $top, $x + $w, $top - $r + $k, $x + $w, $top - $r,
            $x + $w, $bottom + $r,
            $x + $w, $bottom + $r - $k, $x + $w - $r + $k, $bottom, $x + $w - $r, $bottom,
            $x + $r, $bottom,
            $x + $r - $k, $bottom, $x, $bottom + $r - $k, $x, $bottom + $r,
            $x, $top - $r,
            $x, $top - $r + $k, $x + $r - $k, $top, $x + $r, $top
        );
    }

    /** Circle outline. */
    public function circle(float $cx, float $cy, float $r, string $stroke, float $lineWidth): void
    {
        $k = 0.5523 * $r;
        $y = $this->height - $cy;
        $this->ops[] = sprintf(
            '%s RG %.2F w %.2F %.2F m %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F %.2F %.2F %.2F %.2F c '
            . '%.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F %.2F %.2F %.2F %.2F c S',
            self::rgb($stroke), $lineWidth,
            $cx + $r, $y,
            $cx + $r, $y + $k, $cx + $k, $y + $r, $cx, $y + $r,
            $cx - $k, $y + $r, $cx - $r, $y + $k, $cx - $r, $y,
            $cx - $r, $y - $k, $cx - $k, $y - $r, $cx, $y - $r,
            $cx + $k, $y - $r, $cx + $r, $y - $k, $cx + $r, $y
        );
    }

    public function line(float $x1, float $y1, float $x2, float $y2, string $color, float $lineWidth): void
    {
        $this->ops[] = sprintf('%s RG %.2F w %.2F %.2F m %.2F %.2F l S',
            self::rgb($color), $lineWidth, $x1, $this->height - $y1, $x2, $this->height - $y2);
    }

    /** A rule with a small diamond in the middle — the classic book flourish. */
    public function ornament(float $cx, float $y, float $half, string $color): void
    {
        $this->line($cx - $half, $y, $cx - 9, $y, $color, 0.5);
        $this->line($cx + 9, $y, $cx + $half, $y, $color, 0.5);
        $py = $this->height - $y;
        $this->ops[] = sprintf('%s rg %.2F %.2F m %.2F %.2F l %.2F %.2F l %.2F %.2F l f',
            self::rgb($color), $cx, $py + 3.5, $cx + 3.5, $py, $cx, $py - 3.5, $cx - 3.5, $py);
    }

    /** The finished file: header, objects, cross-reference table, trailer. */
    public function output(string $title): string
    {
        $content = implode("\n", $this->ops);
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        ];
        $fonts = '';
        $id = 4;
        foreach (self::FONTS as [$name, $base]) {
            $objects[$id] = "<< /Type /Font /Subtype /Type1 /BaseFont /$base /Encoding /WinAnsiEncoding >>";
            $fonts .= "/$name $id 0 R ";
            $id++;
        }
        $objects[3] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << %s>> >> /Contents %d 0 R >>',
            $this->width, $this->height, $fonts, $id);
        $objects[$id] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
        $info = $id + 1;
        $objects[$info] = '<< /Title ' . self::literal(self::encode($title)) . ' /Producer (Echoo) /CreationDate (D:' . gmdate('YmdHis') . "Z) >>";
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "$number 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        return $pdf . 'trailer' . "\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R /Info $info 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }

    /** "A8834A" → "0.659 0.514 0.290" (PDF colours go from 0 to 1). */
    private static function rgb(string $hex): string
    {
        [$r, $g, $b] = array_map(static fn($pair) => hexdec($pair) / 255, str_split($hex, 2));
        return sprintf('%.3F %.3F %.3F', $r, $g, $b);
    }

    /** A PDF string: (text) with \ ( ) escaped. */
    private static function literal(string $bytes): string
    {
        return '(' . strtr($bytes, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '\\r', "\n" => '\\n']) . ')';
    }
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
