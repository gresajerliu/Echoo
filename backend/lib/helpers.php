<?php
/**
 * =====================================================================
 * ECHOO · backend/lib/helpers.php — small everyday helpers
 * ---------------------------------------------------------------------
 * WHAT:  Escaping text for HTML, making IDs, initials and URL slugs,
 *        and working with dates (today, ISO times for JavaScript).
 * WHY:   These little jobs happen in many places. Writing them once keeps
 *        the results identical everywhere (e.g. initials are always built
 *        the same way as the old frontend did).
 * COURSE: Java 1 (variables, string functions, operators, if/else,
 *        htmlspecialchars for safe output),
 *        Java 3 (arrays: array_map, array_filter, explode/implode;
 *        Date/Time: date(), DateTimeImmutable, formats, time zones).
 * CONNECTS TO: used by actions.php (new IDs, initials, today's date),
 *        repository.php (ISO times for messages), api/install.php (HTML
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
