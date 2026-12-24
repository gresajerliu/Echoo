<?php
/**
 * =====================================================================
 * ECHOO · backend/lib/helpers.php — small everyday helpers
 * ---------------------------------------------------------------------
 * WHAT:  Escaping text for HTML, making IDs, initials and URL slugs,
 *        working with dates (today, ISO times for JavaScript), and the
 *        English ⇄ Albanian translation helper echoo_t() with money and
 *        date formats for each language.
 * WHY:   These little jobs happen in many places. Writing them once keeps
 *        the results identical everywhere (e.g. initials are always built
 *        the same way as the old frontend did).
 * COURSE: Java 1 (variables, string functions, operators, if/else,
 *        htmlspecialchars for safe output),
 *        Java 3 (arrays: array_map, array_filter, explode/implode; a
 *        MULTIDIMENSIONAL array of month/day names per language;
 *        Date/Time: date(), DateTimeImmutable, formats, time zones),
 *        Java 2 (reading data/translations-sq.json from disk).
 * CONNECTS TO: used by actions.php (new IDs, initials, today's date),
 *        repository.php (ISO times for orders), api/install.php (HTML
 *        escaping), install.php (colours for demo users).
 * =====================================================================
 */
declare(strict_types=1);

/** Safe HTML output — the same function as awd_h() in Java 8. */
function echoo_h(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * New unique ID like "b-m4x2k9-3f9a1c" — same style as makeId() in the old
 * main.js, so new rows look like the seed rows. random_bytes() is
 * cryptographically random (Java 7), so IDs cannot be guessed.
 */
function echoo_new_id(string $prefix): string
{
    return $prefix . '-' . base_convert((string)time(), 10, 36) . '-' . bin2hex(random_bytes(4));
}

/** "Leona Berisha" → "LB" (first letter of the first two words). — Java 1 + 3 */
function echoo_initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $letters = array_map(static fn(string $part): string => mb_substr($part, 0, 1), array_slice($parts, 0, 2));
    return mb_strtoupper(implode('', $letters)) ?: 'ES';
}

/** "Computer Science!" → "computer-science" for category IDs. */
function echoo_slug(string $name): string
{
    $slug = strtolower(trim($name));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    return trim($slug, '-');
}

/** Avatar colour picked in rotation, like the old frontend: sage, blue, plum, sand. */
function echoo_color_for(int $index): string
{
    $colors = ['sage', 'blue', 'plum', 'sand'];
    return $colors[$index % count($colors)];
}

/**
 * Cover artwork used when a listing has no photo, chosen from its subject.
 * Same mapping that main.js used before (an associative array — Java 3).
 */
function echoo_cover_for(string $categoryId): string
{
    $covers = [
        'computer-science' => 'algorithms', 'mathematics' => 'calculus',
        'engineering' => 'design', 'economics' => 'economics',
        'business' => 'business', 'languages' => 'english',
        'medicine' => 'biology', 'law' => 'law', 'psychology' => 'thinking',
    ];
    return $covers[$categoryId] ?? 'design';
}

/** Today's date as YYYY-MM-DD in the configured time zone (Java 3). */
function echoo_today(): string
{
    return (new DateTimeImmutable('now'))->format('Y-m-d');
}

/** Current time with milliseconds for DATETIME(3) columns, stored in UTC. */
function echoo_now_utc(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
}

/**
 * MySQL "2025-05-20 10:15:00.000" (UTC) → "2025-05-20T10:15:00.000Z",
 * the ISO 8601 format JavaScript's new Date() understands. — Java 3
 */
function echoo_iso_time(string $mysqlUtc): string
{
    $date = new DateTimeImmutable($mysqlUtc, new DateTimeZone('UTC'));
    return $date->format('Y-m-d\TH:i:s.v\Z');
}

/** ISO time from the seed file ("...Z") → MySQL UTC DATETIME(3). */
function echoo_iso_to_mysql(string $iso): string
{
    return (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
}

/* =====================================================================
 * LANGUAGES — English (en) and Albanian (sq)
 * ===================================================================== */

const ECHOO_LANGS = ['en', 'sq'];

/**
 * Month and day names for each language — a multidimensional array
 * (Java 3): $calendar['sq']['months'][11] === 'dhjetor'.
 */
const ECHOO_CALENDAR = [
    'en' => [
        'months' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
        'short'  => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
        'days'   => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
        'dshort' => ['SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT'],
    ],
    'sq' => [
        'months' => ['janar', 'shkurt', 'mars', 'prill', 'maj', 'qershor', 'korrik', 'gusht', 'shtator', 'tetor', 'nëntor', 'dhjetor'],
        'short'  => ['jan', 'shk', 'mar', 'pri', 'maj', 'qer', 'kor', 'gus', 'sht', 'tet', 'nën', 'dhj'],
        'days'   => ['e diel', 'e hënë', 'e martë', 'e mërkurë', 'e enjte', 'e premte', 'e shtunë'],
        'dshort' => ['DIE', 'HËN', 'MAR', 'MËR', 'ENJ', 'PRE', 'SHT'],
    ],
];

/**
 * The Albanian dictionary: { "English text": "Teksti shqip", ... }.
 * One JSON file is used by PHP (here) AND by the browser (footer.php puts
 * it into the page for assets/js/i18n.js), so both always agree.
 * English needs no dictionary: the keys ARE the English text.
 */
function echoo_translations(string $lang): array
{
    static $cache = [];
    if ($lang === 'en' || !in_array($lang, ECHOO_LANGS, true)) {
        return [];
    }
    if (!isset($cache[$lang])) {
        $path = ECHOO_BACKEND . '/data/translations-' . $lang . '.json';
        $json = is_file($path) ? file_get_contents($path) : false;
        $data = $json === false ? null : json_decode($json, true);
        $cache[$lang] = is_array($data) ? $data : [];
    }
    return $cache[$lang];
}

/**
 * Translate one English text into the visitor's language.
 * Placeholders in braces are filled from $vars AFTER translating:
 *   echoo_t('Welcome back, {name}.', ['name' => 'Leon'])
 *   → en: "Welcome back, Leon."   sq: "Mirë se u ktheve, Leon."
 * Unknown text is returned unchanged (English), never an error.
 */
function echoo_t(string $text, array $vars = [], ?string $lang = null): string
{
    $lang ??= echoo_lang();
    $out = echoo_translations($lang)[$text] ?? $text;
    foreach ($vars as $key => $value) {
        $out = str_replace('{' . $key . '}', (string)$value, $out);
    }
    return $out;
}

/** €12.50 in English, 12,50 € in Albanian (Java 1: number_format). */
function echoo_format_money(float $amount, ?string $lang = null): string
{
    $lang ??= echoo_lang();
    return $lang === 'sq'
        ? number_format($amount, 2, ',', '.') . ' €'
        : '€' . number_format($amount, 2, '.', ',');
}

/**
 * "2026-12-24T13:05:00.000Z" → "24 December 2026, 14:05" (en) or
 * "24 dhjetor 2026, 14:05" (sq), in the site's time zone (Java 3).
 */
function echoo_format_datetime(string $iso, ?string $lang = null): string
{
    $lang ??= echoo_lang();
    $names = ECHOO_CALENDAR[$lang] ?? ECHOO_CALENDAR['en'];
    $date = (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone(date_default_timezone_get()));
    return $date->format('j') . ' ' . $names['months'][(int)$date->format('n') - 1] . ' ' . $date->format('Y, H:i');
}

/** "Thursday, December 24" / "e enjte, 24 dhjetor" for dashboard headings. */
function echoo_format_day_label(DateTimeImmutable $date, ?string $lang = null): string
{
    $lang ??= echoo_lang();
    $names = ECHOO_CALENDAR[$lang] ?? ECHOO_CALENDAR['en'];
    $day = $names['days'][(int)$date->format('w')];
    $month = $names['months'][(int)$date->format('n') - 1];
    return $lang === 'sq'
        ? $day . ', ' . $date->format('j') . ' ' . $month
        : $day . ', ' . $month . ' ' . $date->format('j');
}