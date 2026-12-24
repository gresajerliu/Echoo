<?php
/**
 * =====================================================================
 * ECHOO · backend/lib/validate.php — checking every form on the server
 * ---------------------------------------------------------------------
 * WHAT:  One function per form (register, login, book, profile, checkout,
 *        order status, preferences, report, subject). Each one takes the raw input, trims it, checks
 *        type, length, format and allowed values, and returns CLEAN data —
 *        or throws EchooValidationException with a message per field.
 * WHY:   The JavaScript checks in the browser are only for comfort: anyone
 *        can skip them with DevTools or curl. The server must check again
 *        before anything touches MySQL. Like awd9_valido_aplikimin(), these
 *        functions never INSERT anything, so tests/qa.php can test them
 *        without a database.
 * COURSE: Java 9 (filter_var with FILTER_VALIDATE_EMAIL / INT / FLOAT and
 *        min_range/max_range options, ADVANCED filters: filter_var_array
 *        with one rule per field, FILTER_VALIDATE_REGEXP, FILTER_CALLBACK
 *        for a Luhn card check, whitelist with in_array(..., true),
 *        Unicode name regex \p{L}, length limits in bytes/characters,
 *        filters.php returning ['data' => ..., 'errors' => ...]).
 * CONNECTS TO: actions.php calls these before every write.
 *        The error texts match the ones the old main.js showed, so the
 *        frontend looks the same; main.js prints them in [data-error].
 * =====================================================================
 */
declare(strict_types=1);

const ECHOO_CONDITIONS = ['New', 'Like New', 'Good', 'Acceptable'];
const ECHOO_STATUSES   = ['Available', 'Reserved', 'Sold'];
const ECHOO_LEVELS     = ['Elementary (1–5)', 'Lower Secondary (6–9)', 'High School (10–12)', 'Bachelor', 'Master', 'Doctorate'];

/** Reads a field as a trimmed string; non-strings (arrays, numbers…) → ''. */
function echoo_field(array $input, string $key): string
{
    $value = $input[$key] ?? '';
    if (is_int($value) || is_float($value)) {
        $value = (string)$value;
    }
    return is_string($value) ? trim($value) : '';
}

/** True when the text is valid UTF-8 and its length (in characters) fits. */
function echoo_len_ok(string $value, int $min, int $max): bool
{
    if (!mb_check_encoding($value, 'UTF-8')) {
        return false;
    }
    $len = mb_strlen($value);
    return $len >= $min && $len <= $max;
}

/** Person's name: letters (any language), spaces, . ' - — Java 9 regex. */
function echoo_valid_person_name(string $name): bool
{
    return echoo_len_ok($name, 2, 100)
        && (bool)preg_match('/^[\p{L}\p{M}][\p{L}\p{M} .\'’-]{1,99}$/u', $name);
}

/** Email: filter_var + a length limit, stored lowercase. */
function echoo_clean_email(string $email): ?string
{
    $email = strtolower($email);
    return (strlen($email) <= 150 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) ? $email : null;
}

/* ------------------------------ forms -------------------------------- */

/** Registration form — "Create account" page. */
function echoo_validate_register(array $in): array
{
    $errors = [];
    $name = echoo_field($in, 'name');
    $email = echoo_clean_email(echoo_field($in, 'email'));
    $password = is_string($in['password'] ?? null) ? $in['password'] : '';
    $confirm = is_string($in['confirm'] ?? null) ? $in['confirm'] : '';
    $role = echoo_field($in, 'role');

    if (!echoo_valid_person_name($name)) {
        $errors['name'] = 'Please enter your full name (letters only, 2–100 characters).';
    }
    if ($email === null) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    // 72 bytes is the most bcrypt (password_hash default) actually uses.
    if (strlen($password) < 6 || strlen($password) > 72) {
        $errors['password'] = 'Choose a password with at least 6 characters.';
    } elseif (!hash_equals($password, $confirm)) {
        $errors['confirm'] = 'Those passwords do not match yet.';
    }
    if (!in_array($role, ['buyer', 'seller'], true)) {
        $role = 'buyer'; // nobody can register themselves as admin
    }
    $study = echoo_validate_study_fields($in, false, $errors);

    if ($errors) {
        throw new EchooValidationException($errors);
    }
    return ['name' => $name, 'email' => $email, 'password' => $password, 'role' => $role] + $study;
}

/** Login form. Only shape checks — the real check is password_verify. */
function echoo_validate_login(array $in): array
{
    $email = echoo_clean_email(echoo_field($in, 'email'));
    $password = is_string($in['password'] ?? null) ? $in['password'] : '';
    if ($email === null || $password === '' || strlen($password) > 72) {
        throw new EchooValidationException(['email' => 'That email and password combination was not found. Try a demo account below.']);
    }
    return ['email' => $email, 'password' => $password, 'remember' => ($in['remember'] ?? false) === true];
}

/** "  University   of Tirana " → "University of Tirana" (one space between words). */
function echoo_clean_university(string $name): string
{
    return mb_check_encoding($name, 'UTF-8') ? trim(preg_replace('/\s+/u', ' ', $name) ?? '') : $name;
}

/** University / faculty / program — shared by register, profile and book forms. */
function echoo_validate_study_fields(array $in, bool $required, array &$errors): array
{
    $out = [];
    foreach (['university', 'faculty', 'program'] as $key) {
        $value = echoo_field($in, $key);
        if ($key === 'university') {
            $value = echoo_clean_university($value);
        }
        if (($required && $value === '') || !echoo_len_ok($value, 0, 150)) {
            $errors[$key] = 'Please fill in all required fields and choose a valid subject, price, and condition.';
        }
        $out[$key] = $value;
    }
    return $out;
}

/**
 * "Add a book" / "Edit listing" form.
 * $categoryIds = subjects that exist right now (whitelist from the DB).
 */
function echoo_validate_book(array $in, array $categoryIds): array
{
    $errors = [];
    $generic = 'Please fill in all required fields and choose a valid subject, price, and condition.';

    $title = echoo_field($in, 'title');
    $author = echoo_field($in, 'author');
    $isbn = echoo_field($in, 'isbn');
    $description = echoo_field($in, 'description');
    $category = echoo_field($in, 'category');
    $condition = echoo_field($in, 'condition');
    $course = echoo_field($in, 'course');
    $level = echoo_field($in, 'level');

    if (!echoo_len_ok($title, 1, 200))  { $errors['title'] = $generic; }
    if (!echoo_len_ok($author, 1, 150)) { $errors['author'] = $generic; }
    if (!echoo_len_ok($description, 1, 5000)) { $errors['description'] = $generic; }

    // ISBN: digits (and hyphens/spaces) that make 10 or 13 characters; ISBN-10 may end in X.
    $isbnDigits = strtoupper(preg_replace('/[\s-]/', '', $isbn) ?? '');
    if (!preg_match('/^(\d{9}[\dX]|\d{13})$/', $isbnDigits)) {
        $errors['isbn'] = 'Please enter a 10- or 13-digit ISBN.';
    }
    if (!in_array($category, $categoryIds, true))        { $errors['category'] = $generic; }
    if (!in_array($condition, ECHOO_CONDITIONS, true))   { $errors['condition'] = $generic; }

    // Prices: FILTER_VALIDATE_FLOAT with a range (Java 9 filter options).
    $price = filter_var(echoo_field($in, 'price'), FILTER_VALIDATE_FLOAT, ['options' => ['min_range' => 0, 'max_range' => 10000]]);
    if ($price === false) { $errors['price'] = $generic; }
    $originalRaw = echoo_field($in, 'originalPrice');
    $original = $originalRaw === '' ? 0.0
        : filter_var($originalRaw, FILTER_VALIDATE_FLOAT, ['options' => ['min_range' => 0, 'max_range' => 10000]]);
    if ($original === false) { $errors['originalPrice'] = $generic; $original = 0.0; }

    $study = echoo_validate_study_fields($in, true, $errors);
    if (!echoo_len_ok($course, 0, 150)) { $errors['course'] = $generic; }
    if ($level !== '' && !in_array($level, ECHOO_LEVELS, true)) { $level = ''; }

    // Photos: up to four. Each is either a URL of a photo we already store
    // or a new data URL; files.php checks the content later.
    $images = $in['images'] ?? [];
    if (!is_array($images) || count($images) > 4 || array_filter($images, static fn($v) => !is_string($v))) {
        $errors['image'] = 'Choose up to four photos in total.';
        $images = [];
    }

    if ($errors) {
        throw new EchooValidationException($errors);
    }
    return [
        'title' => $title, 'author' => $author, 'isbn' => $isbnDigits,
        'description' => $description, 'category' => $category, 'condition' => $condition,
        'price' => round((float)$price, 2), 'originalPrice' => round((float)$original, 2),
        'course' => $course === '' ? 'General studies' : $course,
        'level' => $level === '' ? null : $level,
        'images' => array_values($images),
    ] + $study;
}

/** "Edit profile" form. */
function echoo_validate_profile(array $in): array
{
    $errors = [];
    $name = echoo_field($in, 'name');
    $bio = echoo_field($in, 'bio');
    if (!echoo_valid_person_name($name)) {
        $errors['name'] = 'Please enter your full name (letters only, 2–100 characters).';
    }
    if (!echoo_len_ok($bio, 0, 600)) {
        $errors['bio'] = 'Your bio can be up to 600 characters.';
    }
    $study = echoo_validate_study_fields($in, false, $errors);
    $avatar = $in['avatar'] ?? null;
    if ($avatar !== null && !is_string($avatar)) {
        $errors['avatar'] = 'That photo could not be opened.';
    }
    if ($errors) {
        throw new EchooValidationException($errors);
    }
    return ['name' => $name, 'bio' => $bio, 'avatar' => ($avatar === '' ? null : $avatar)] + $study;
}

/* =====================================================================
 * CHECKOUT — the payment page (Java 9 "advanced filters")
 * ===================================================================== */

/** Where buyer and seller can meet. Keys are stored, labels are translated. */
const ECHOO_PICKUP_POINTS = [
    'library' => 'University library, main entrance',
    'cafe'    => 'Student centre café',
    'faculty' => 'Front desk of the seller’s faculty',
];

/** Delivery to a home address costs a flat fee; pickup is free. */
const ECHOO_DELIVERY_FEE = 3.00;

/**
 * DEMO payment cards (the same numbers payment providers publish for tests).
 * Only these are accepted, so nobody is tempted to type a real card:
 *   'ok'                 → the payment goes through
 *   'declined'           → EchooPaymentException (HTTP 402)
 *   'insufficient_funds' → EchooPaymentException (HTTP 402)
 */
const ECHOO_DEMO_CARDS = [
    '4242424242424242' => 'ok',                  // Visa
    '5555555555554444' => 'ok',                  // Mastercard
    '378282246310005'  => 'ok',                  // American Express
    '4000000000000002' => 'declined',
    '4000000000009995' => 'insufficient_funds',
];

/**
 * Luhn check — the checksum every real card number has. Used as a
 * FILTER_CALLBACK, so it returns the clean digits or false.
 * "4242 4242 4242 4242" → "4242424242424242"
 */
function echoo_filter_card_number(mixed $value): string|false
{
    if (!is_string($value)) {
        return false;
    }
    $digits = preg_replace('/[\s-]/', '', $value) ?? '';
    if (!preg_match('/^\d{12,19}$/', $digits)) {
        return false;
    }
    $sum = 0;
    $double = false;
    for ($i = strlen($digits) - 1; $i >= 0; $i--) {
        $n = (int)$digits[$i];
        if ($double) {
            $n *= 2;
            if ($n > 9) {
                $n -= 9;
            }
        }
        $sum += $n;
        $double = !$double;
    }
    return $sum % 10 === 0 ? $digits : false;
}

/** Card brand from the first digits (only the brand + last 4 are stored). */
function echoo_card_brand(string $digits): string
{
    return match (true) {
        (bool)preg_match('/^4/', $digits)                          => 'Visa',
        (bool)preg_match('/^(5[1-5]|2(2[2-9]|[3-6]\d|7[01]|720))/', $digits) => 'Mastercard',
        (bool)preg_match('/^3[47]/', $digits)                      => 'American Express',
        default                                                    => 'Card',
    };
}

/** FILTER_CALLBACK helper: trimmed text of $min..$max characters, else false. */
function echoo_filter_text(int $min, int $max): callable
{
    return static function (mixed $value) use ($min, $max): string|false {
        if (!is_string($value)) {
            return false;
        }
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
        return echoo_len_ok($value, $min, $max) ? $value : false;
    };
}

/**
 * Language + theme from the header switches, and the cookie banner's answer
 * ('all' or 'essential'). Unknown values are ignored; at least one is needed.
 */
function echoo_validate_prefs(array $in): array
{
    $lang = filter_var(echoo_field($in, 'lang'), FILTER_VALIDATE_REGEXP, ['options' => ['regexp' => '/^(en|sq)$/']]);
    $theme = filter_var(echoo_field($in, 'theme'), FILTER_VALIDATE_REGEXP, ['options' => ['regexp' => '/^(light|dark|system)$/']]);
    $cookies = filter_var(echoo_field($in, 'cookies'), FILTER_VALIDATE_REGEXP, ['options' => ['regexp' => '/^(all|essential)$/']]);
    if ($lang === false && $theme === false && $cookies === false) {
        throw new EchooValidationException(['lang' => 'Choose English or Albanian, and a light or dark look.']);
    }
    return [
        'lang'    => $lang === false ? null : $lang,
        'theme'   => $theme === false ? null : $theme,
        'cookies' => $cookies === false ? null : $cookies,
    ];
}

/**
 * The checkout form. ONE filter_var_array() call checks every field with
 * its own rule (Java 9 advanced filters):
 *   FILTER_VALIDATE_REGEXP  → ids, phone, postcode, CVC, choices
 *   FILTER_VALIDATE_EMAIL   → email
 *   FILTER_VALIDATE_INT     → expiry month 1–12, year this year … +15
 *   FILTER_CALLBACK         → names, address (length + Unicode), card
 *                             number (Luhn checksum)
 * Then the rules that depend on each other (card fields only for card
 * payments, address only for delivery, expiry not in the past).
 * Returns clean data; the full card number and CVC are returned only so
 * order.create can check the demo card — they are never stored.
 */
function echoo_validate_checkout(array $in): array
{
    $keys = ['bookId', 'name', 'email', 'phone', 'fulfillment', 'pickupPoint', 'address', 'city',
        'postcode', 'note', 'method', 'cardName', 'cardNumber', 'expMonth', 'expYear', 'cvc'];
    $raw = [];
    foreach ($keys as $key) {
        $raw[$key] = echoo_field($in, $key);     // arrays / objects become ''
    }
    // "07" → "7" (FILTER_VALIDATE_INT refuses leading zeros), "28" → "2028".
    $raw['expMonth'] = ltrim($raw['expMonth'], '0');
    if (preg_match('/^\d{2}$/', $raw['expYear'])) {
        $raw['expYear'] = '20' . $raw['expYear'];
    }
    $year = (int)date('Y');
    $regexp = static fn(string $pattern): array => ['filter' => FILTER_VALIDATE_REGEXP, 'options' => ['regexp' => $pattern]];

    $clean = filter_var_array($raw, [
        'bookId'      => $regexp('/^[a-z]-[a-z0-9-]{1,36}$/'),
        'name'        => ['filter' => FILTER_CALLBACK, 'options' => static fn($v) => is_string($v) && echoo_valid_person_name(trim($v)) ? trim($v) : false],
        'email'       => ['filter' => FILTER_VALIDATE_EMAIL],
        'phone'       => $regexp('/^\+?[0-9][0-9 ()-]{6,18}[0-9]$/'),
        'fulfillment' => $regexp('/^(pickup|delivery)$/'),
        'pickupPoint' => $regexp('/^(' . implode('|', array_keys(ECHOO_PICKUP_POINTS)) . ')$/'),
        'address'     => ['filter' => FILTER_CALLBACK, 'options' => echoo_filter_text(5, 160)],
        'city'        => ['filter' => FILTER_CALLBACK, 'options' => echoo_filter_text(2, 80)],
        'postcode'    => $regexp('/^\d{4,5}$/'),
        'note'        => ['filter' => FILTER_CALLBACK, 'options' => echoo_filter_text(0, 300)],
        'method'      => $regexp('/^(card|cash)$/'),
        'cardName'    => ['filter' => FILTER_CALLBACK, 'options' => static fn($v) => is_string($v) && echoo_valid_person_name(trim($v)) ? trim($v) : false],
        'cardNumber'  => ['filter' => FILTER_CALLBACK, 'options' => 'echoo_filter_card_number'],
        'expMonth'    => ['filter' => FILTER_VALIDATE_INT, 'options' => ['min_range' => 1, 'max_range' => 12]],
        'expYear'     => ['filter' => FILTER_VALIDATE_INT, 'options' => ['min_range' => $year, 'max_range' => $year + 15]],
        'cvc'         => $regexp('/^\d{3,4}$/'),
    ]);

    $errors = [];
    $need = static function (string $key, string $message) use (&$errors, $clean): void {
        if (!isset($clean[$key]) || $clean[$key] === false || $clean[$key] === null) {
            $errors[$key] = $message;
        }
    };
    $need('bookId', 'That listing no longer exists.');
    $need('name', 'Please enter your full name (letters only, 2–100 characters).');
    $need('email', 'Please enter a valid email address.');
    $need('phone', 'Please enter a phone number we can pass to the seller, e.g. +383 44 123 456.');
    $need('fulfillment', 'Choose pickup on campus or delivery.');
    $need('method', 'Choose how you would like to pay.');
    if (strlen((string)($clean['email'] ?? '')) > 150) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    $delivery = ($clean['fulfillment'] ?? '') === 'delivery';
    if ($delivery) {
        $need('address', 'Please enter the street and number for delivery.');
        $need('city', 'Please enter your city.');
        $need('postcode', 'Please enter a 4- or 5-digit postcode.');
    } else {
        $need('pickupPoint', 'Choose where you would like to pick up the book.');
    }
    if (($clean['note'] ?? '') === false) {
        $errors['note'] = 'Notes for the seller can be up to 300 characters.';
    }

    $card = ($clean['method'] ?? '') === 'card';
    if ($card) {
        $need('cardName', 'Please enter the name shown on the card.');
        $need('cardNumber', 'That card number is not valid. Check the digits.');
        $need('expMonth', 'Check the expiry date (MM / YY).');
        $need('expYear', 'Check the expiry date (MM / YY).');
        $need('cvc', 'The security code has 3 or 4 digits.');
        // Expiry: the card works until the LAST day of its month (Java 3 dates).
        if (!isset($errors['expMonth']) && !isset($errors['expYear'])) {
            $end = (new DateTimeImmutable(sprintf('%04d-%02d-01', $clean['expYear'], $clean['expMonth'])))->modify('last day of this month 23:59:59');
            if ($end < new DateTimeImmutable('now')) {
                $errors['expMonth'] = 'This card has expired.';
            }
        }
        if (!isset($errors['cardNumber']) && !isset($errors['cvc'])) {
            $amex = echoo_card_brand((string)$clean['cardNumber']) === 'American Express';
            if (strlen((string)$clean['cvc']) !== ($amex ? 4 : 3)) {
                $errors['cvc'] = $amex ? 'American Express cards have a 4-digit security code.' : 'The security code has 3 digits.';
            }
        }
    }

    if ($errors) {
        throw new EchooValidationException($errors);
    }
    return [
        'bookId'      => $clean['bookId'],
        'name'        => $clean['name'],
        'email'       => strtolower((string)$clean['email']),
        'phone'       => preg_replace('/\s+/', ' ', (string)$clean['phone']),
        'fulfillment' => $delivery ? 'delivery' : 'pickup',
        'pickupPoint' => $delivery ? null : $clean['pickupPoint'],
        'address'     => $delivery ? $clean['address'] : '',
        'city'        => $delivery ? $clean['city'] : '',
        'postcode'    => $delivery ? $clean['postcode'] : '',
        'note'        => (string)($clean['note'] ?: ''),
        'method'      => $card ? 'card' : 'cash',
        'cardName'    => $card ? $clean['cardName'] : null,
        'cardNumber'  => $card ? $clean['cardNumber'] : null,
        'cvc'         => $card ? $clean['cvc'] : null,
    ];
}

/** Order status changes from the "My orders" page. */
function echoo_validate_order_status(array $in): array
{
    $id = filter_var(echoo_field($in, 'id'), FILTER_VALIDATE_REGEXP, ['options' => ['regexp' => '/^o-[a-z0-9-]{1,36}$/']]);
    $status = filter_var(echoo_field($in, 'status'), FILTER_VALIDATE_REGEXP, ['options' => ['regexp' => '/^(Completed|Cancelled)$/']]);
    if ($id === false) {
        throw new EchooHttpException(404, 'That order no longer exists.');
    }
    if ($status === false) {
        throw new EchooValidationException(['status' => 'Choose Completed or Cancelled.']);
    }
    return ['id' => $id, 'status' => $status];
}

/** "Report this listing". */
function echoo_validate_report(array $in): array
{
    $reason = echoo_field($in, 'reason');
    if (!echoo_len_ok($reason, 3, 500)) {
        throw new EchooValidationException(['reason' => 'Please describe the problem in 3–500 characters.']);
    }
    return ['bookId' => echoo_field($in, 'id'), 'reason' => $reason];
}

/** Admin: subject name. */
function echoo_validate_category_name(array $in): string
{
    $name = echoo_field($in, 'name');
    if (!echoo_len_ok($name, 2, 80) || echoo_slug($name) === '') {
        throw new EchooValidationException(['name' => 'Subject names need 2–80 characters, including a letter or number.']);
    }
    return $name;
}

/** admin.php → Universities: the name to add, or the new name when renaming. */
function echoo_validate_university_name(array $in): string
{
    $name = echoo_clean_university(echoo_field($in, 'name'));
    if (!echoo_len_ok($name, 2, 150) || !preg_match('/[\p{L}\p{N}]/u', $name)) {
        throw new EchooValidationException(['name' => 'University names need 2–150 characters, including a letter or number.']);
    }
    return $name;
}

/** The id of a row on the universities list (a whole number from a form). */
function echoo_validate_university_id(array $in): int
{
    $id = filter_var(echoo_field($in, 'id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new EchooHttpException(404, 'That university is no longer on the list.');
    }
    return $id;
}

/**
 * Explore page filters (?q=…&category=…&sort=…) — Java 9.
 * Nothing from the URL reaches SQL unchecked: text is length-limited,
 * choices are whitelisted, prices go through FILTER_VALIDATE_FLOAT, and an
 * unknown sort silently falls back to "recent".
 * Invalid filters are dropped instead of failing — a bad link still shows books.
 */
const ECHOO_SORTS = ['recent', 'price_asc', 'price_desc', 'title'];

function echoo_validate_search(array $in): array
{
    $price = static function (string $value): ?float {
        $number = filter_var($value, FILTER_VALIDATE_FLOAT, ['options' => ['min_range' => 0, 'max_range' => 10000]]);
        return $number === false ? null : (float)$number;
    };
    $q = echoo_field($in, 'q');
    $category = echoo_field($in, 'category');
    $condition = echoo_field($in, 'condition');
    $level = echoo_field($in, 'level');
    $university = echoo_field($in, 'university');
    $program = echoo_field($in, 'program');
    $sort = echoo_field($in, 'sort');
    return [
        'q'          => echoo_len_ok($q, 0, 100) ? $q : '',
        'category'   => preg_match('/^[a-z0-9-]{1,60}$/', $category) ? $category : '',
        'condition'  => in_array($condition, ECHOO_CONDITIONS, true) ? $condition : '',
        'level'      => in_array($level, ECHOO_LEVELS, true) ? $level : '',
        'university' => echoo_len_ok($university, 0, 150) ? $university : '',  // '1' = universities only
        'program'    => echoo_len_ok($program, 0, 150) ? $program : '',
        'min'        => $price(echoo_field($in, 'min')),
        'max'        => $price(echoo_field($in, 'max')),
        'sort'       => in_array($sort, ECHOO_SORTS, true) ? $sort : 'recent',
    ];
}
