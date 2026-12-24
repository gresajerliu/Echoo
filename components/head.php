<?php
/**
 * =====================================================================
 * ECHOO · components/head.php — top of every page
 * ---------------------------------------------------------------------
 * WHAT:  Prints <!doctype html>, the <head> (title, meta tags, fonts,
 *        Bootstrap, Echoo's CSS files) and opens <body>. The <html> tag gets
 *        the visitor's language (lang="en"/"sq") and theme (data-theme) from
 *        their cookies, so the page is drawn in the right colours at once,
 *        without a light flash before JavaScript runs.
 * WHY:   Written once, required by every page — change a CSS version or
 *        add a meta tag here and every page gets it. Same job as
 *        components/header.php in the Java 2 course projects.
 * COURSE: Java 2 (reusable components with require, $titulli/$pageTitle
 *        set by the page before including), Java 1 (echoo_h() =
 *        htmlspecialchars for safe output), Java 7 (language + theme cookies
 *        read by echoo_lang() / echoo_theme() in backend/lib/auth.php).
 * CONNECTS TO: required by index.php and admin.php (they set $pageTitle,
 *        and optionally $extraStyles = ['admin-page'] for extra CSS).
 *        Closed by components/footer.php (</body></html>).
 * =====================================================================
 */
declare(strict_types=1);
if (!defined('ECHOO_PAGE')) { http_response_code(404); exit; } // not a page on its own

$pageTitle = $pageTitle ?? 'Echoo';
$assetVersion = '20261230'; // bump to make browsers reload the CSS
$pageLang = echoo_lang();
$pageTheme = echoo_theme(); // light | dark | system (system: the CSS follows the OS)
?>
<!doctype html>
<html lang="<?= echoo_h($pageLang) ?>"<?= $pageTheme !== 'system' ? ' data-theme="' . echoo_h($pageTheme) . '"' : '' ?>>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="<?= $pageTheme === 'dark' ? '#16100C' : '#F4ECDF' ?>">
  <meta name="color-scheme" content="<?= $pageTheme === 'system' ? 'light dark' : $pageTheme ?>">
  <meta name="description" content="<?= echoo_h(echoo_t('Discover affordable academic books, buy them from fellow students and give your textbooks another story.')) ?>">
  <title><?= echoo_h($pageTitle) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,500;1,600&family=Manrope:wght@400;500;600;700&family=Newsreader:ital,opsz,wght@0,6..72,400;0,6..72,500;1,6..72,400&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<?php foreach (['style', 'buyer', 'seller', 'admin', 'polish', 'theme'] as $sheet): /* Java 3: loop over an array */ ?>
  <link rel="stylesheet" href="assets/css/<?= $sheet ?>.css?v=<?= $assetVersion ?>">
<?php endforeach; ?>
<?php foreach ($extraStyles ?? [] as $sheet): /* page-specific CSS, e.g. admin.php */ ?>
  <link rel="stylesheet" href="assets/css/<?= echoo_h($sheet) ?>.css?v=<?= $assetVersion ?>">
<?php endforeach; ?>
</head>
<body>
