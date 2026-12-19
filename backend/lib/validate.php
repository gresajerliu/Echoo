<?php
/**
 * =====================================================================
 * ECHOO · backend/lib/validate.php — checking every form on the server
 * ---------------------------------------------------------------------
 * WHAT:  One function per form (register, login, book, profile, message,
 *        report, subject). Each one takes the raw input, trims it, checks
 *        type, length, format and allowed values, and returns CLEAN data —
 *        or throws EchooValidationException with a message per field.
 * WHY:   The JavaScript checks in the browser are only for comfort: anyone
 *        can skip them with DevTools or curl. The server must check again
 *        before anything touches MySQL. Like awd9_valido_aplikimin(), these
 *        functions never INSERT anything, so tests/qa.php can test them
 *        without a database.
 * COURSE: Java 9 (filter_var with FILTER_VALIDATE_EMAIL / INT / FLOAT and
 *        min_range/max_range options, whitelist with in_array(..., true),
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

/** University / faculty / program — shared by register, profile and book forms. */
function echoo_validate_study_fields(array $in, bool $required, array &$errors): array
{
    $out = [];
    foreach (['university', 'faculty', 'program'] as $key) {
        $value = echoo_field($in, $key);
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

/** Chat message. */
function echoo_validate_message(array $in): array
{
    $text = echoo_field($in, 'text');
    $to = echoo_field($in, 'to');
    $book = echoo_field($in, 'bookId');
    $thread = echoo_field($in, 'thread');
    $errors = [];
    if (!echoo_len_ok($text, 1, 2000)) { $errors['message'] = 'Messages can be 1–2000 characters long.'; }
    if (!preg_match('/^[a-z]-[a-z0-9-]{1,36}$/', $to)) { $errors['to'] = 'Choose who to write to.'; }
    if ($book !== '' && !preg_match('/^[a-z]-[a-z0-9-]{1,36}$/', $book)) { $book = ''; }
    if ($thread !== '' && !preg_match('/^[a-z]-[a-z0-9-]{1,36}$/', $thread)) { $thread = ''; }
    if ($errors) {
        throw new EchooValidationException($errors);
    }
    return ['text' => $text, 'to' => $to, 'bookId' => $book ?: null, 'thread' => $thread ?: null];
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
