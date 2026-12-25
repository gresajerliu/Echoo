<?php
/**
 * =====================================================================
 * ECHOO · admin.php — the admin page (plain PHP, no JavaScript needed)
 * ---------------------------------------------------------------------
 * WHAT:  One page with seven tabs, chosen with ?tab=…
 *          overview  → numbers from sp_marketplace_stats + last 7 days
 *          orders    → every order (demo payments), with receipts
 *          history   → every listing change written by the triggers
 *                      (audit_books), filterable, 20 per page
 *          users     → all students, their listing count, block/unblock
 *          reports   → open + resolved reports, "Resolve" / "Remove listing"
 *          subjects  → add / remove subjects
 *          universities → the list students pick from: add, keep the
 *                      ones sellers typed, rename / merge, remove
 *                      (sp_university_list; new ones come from triggers)
 *        Every change is a normal HTML <form method="post"> with a hidden
 *        CSRF token. After a change the page redirects (POST → redirect →
 *        GET) so refreshing never sends the form twice. The language and
 *        theme switch at the bottom of the menu is such a form too: it
 *        sets the same two cookies as the main site (Java 7).
 * WHY:   The JavaScript dashboard (#/admin) is for quick moderation. This
 *        page is the classic server-side admin from the course: the
 *        admin check happens in PHP BEFORE any HTML is sent, so a
 *        non-admin never receives a single byte of the admin page.
 * COURSE: Java 2 (require components/head.php + footer.php), Java 3
 *        (arrays, foreach, dates in local time), Java 5 (PDO, CALL
 *        procedures), Java 6 (audit history from triggers), Java 7
 *        (language/theme cookies), Java 8 (session, role check like
 *        awd_kerko_admin(), CSRF, flash message in $_SESSION), Java 9
 *        (filter_var checks of ?tab, ?page, ?change), Java 10 (try/catch →
 *        friendly message), Java 11 (menu built from an array, active item
 *        with aria-current, breadcrumb), status codes 303 / 403.
 * CONNECTS TO: backend/bootstrap.php, backend/lib/actions.php (re-uses
 *        echoo_action_* so the rules are the same as the API),
 *        components/head.php + footer.php, assets/css/admin-page.css,
 *        api/receipt.php (receipt downloads).
 * URL:   http://localhost/Echoo/admin.php
 * =====================================================================
 */
declare(strict_types=1);

require __DIR__ . '/backend/bootstrap.php';
define('ECHOO_PAGE', true);

/* ---------------------------------------------------------------------
 * 1. Who is this? Only admins may continue. (before any HTML)
 * ------------------------------------------------------------------- */
try {
    echoo_start_session();
    $admin = echoo_current_user();
} catch (Throwable $e) {
    echoo_log_error($e, 'admin-page');
    http_response_code(503);
    exit(echoo_t('The Echoo database is not reachable. Start MySQL in XAMPP and try again.'));
}

if ($admin === null) {
    // Not logged in → go to the login page of the app (303 See Other).
    header('Location: ./#/login', true, 303);
    exit;
}
if ($admin['role'] !== 'admin') {
    http_response_code(403);
    $pageTitle = '403 — ' . echoo_t('Admins only') . ' · Echoo';
    $extraStyles = ['admin-page'];
    $loadApp = false;
    require __DIR__ . '/components/head.php';
    echo '<main class="ap-denied"><h1>403</h1><p>' . echoo_h(echoo_t('This page is for Echoo admins only.')) . '</p><a href="./">' . echoo_h(echoo_t('Back to Echoo')) . '</a></main>';
    require __DIR__ . '/components/footer.php';
    exit;
}

$db = echoo_db();
$csrf = echoo_csrf_token();

/* ---------------------------------------------------------------------
 * 2. Which tab? Only names from this list are accepted. (Java 9 + 11)
 *    The same array draws the side menu below.
 * ------------------------------------------------------------------- */
$tabs = [
    'overview' => ['label' => 'Overview',        'icon' => 'bi-grid'],
    'orders'   => ['label' => 'Orders',          'icon' => 'bi-bag-check'],
    'history'  => ['label' => 'Listing history', 'icon' => 'bi-clock-history'],
    'users'    => ['label' => 'Students',        'icon' => 'bi-people'],
    'reports'  => ['label' => 'Reports',         'icon' => 'bi-flag'],
    'subjects' => ['label' => 'Subjects',        'icon' => 'bi-bookmarks'],
    'universities' => ['label' => 'Universities', 'icon' => 'bi-building'],
];
$tab = $_GET['tab'] ?? 'overview';
if (!is_string($tab) || !isset($tabs[$tab])) {
    $tab = 'overview';
}

/* ---------------------------------------------------------------------
 * 3. A form was sent → check the CSRF token, do the change, remember a
 *    message in the session, and redirect back (Post/Redirect/Get).
 * ------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !hash_equals($csrf, $token)) {
        http_response_code(403);
        exit(echoo_t('Your session expired. Go back, reload the page and try again.'));
    }

    $action = (string)($_POST['action'] ?? '');
    $id = trim((string)($_POST['id'] ?? ''));
    $backTo = (string)($_POST['tab'] ?? 'overview');
    if (!isset($tabs[$backTo])) {
        $backTo = 'overview';
    }

    try {
        if ($action === 'prefs') {
            // Java 7: the same cookies the main site sets with prefs.save.
            $prefs = echoo_validate_prefs($_POST);
            echoo_save_preferences($prefs['lang'], $prefs['theme']);
            $message = $prefs['lang'] !== null ? echoo_t('Language switched to English.') : echoo_t('Theme saved.');
        } elseif ($action === 'block_user') {
            $message = echoo_admin_set_user_active($id, false, $admin);
        } elseif ($action === 'unblock_user') {
            $message = echoo_admin_set_user_active($id, true, $admin);
        } elseif ($action === 'resolve_report') {
            $message = echoo_action_report_resolve(['id' => $id], $admin)['message'];
        } elseif ($action === 'delete_book') {
            $message = echoo_action_admin_book_delete(['id' => $id], $admin)['message'];
        } elseif ($action === 'add_subject') {
            $message = echoo_action_category_add(['name' => (string)($_POST['name'] ?? '')], $admin)['message'];
        } elseif ($action === 'delete_subject') {
            $message = echoo_action_category_delete(['id' => $id], $admin)['message'];
        } elseif ($action === 'add_university') {
            $message = echoo_action_university_add(['name' => (string)($_POST['name'] ?? '')], $admin)['message'];
        } elseif ($action === 'approve_university') {
            $message = echoo_action_university_approve(['id' => $id], $admin)['message'];
        } elseif ($action === 'rename_university') {
            $message = echoo_action_university_rename(['id' => $id, 'name' => (string)($_POST['name'] ?? '')], $admin)['message'];
        } elseif ($action === 'delete_university') {
            $message = echoo_action_university_delete(['id' => $id], $admin)['message'];
        } else {
            $message = echoo_t('Unknown action.');
        }
        $_SESSION['flash'] = ['type' => 'ok', 'text' => $message];
    } catch (EchooValidationException $e) {
        $_SESSION['flash'] = ['type' => 'error', 'text' => echoo_t(implode(' ', $e->errors()) ?: $e->getMessage())];
    } catch (EchooHttpException $e) {
        // Planned errors (validation, "cannot block yourself"…) are safe to show.
        $_SESSION['flash'] = ['type' => 'error', 'text' => echoo_t($e->getMessage())];
    } catch (Throwable $e) {
        echoo_log_error($e, 'admin-page');
        $_SESSION['flash'] = ['type' => 'error', 'text' => echoo_t('That did not work. Please try again.')];
    }
    header('Location: admin.php?tab=' . urlencode($backTo), true, 303);
    exit;
}

// Message from the previous form (shown once, then removed).
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

/* ---------------------------------------------------------------------
 * 4. Read the data this tab needs.
 * ------------------------------------------------------------------- */
$stats = echoo_marketplace_stats();
$openReports = (int)$db->query('SELECT COUNT(*) FROM reports WHERE resolved = 0')->fetchColumn();
$newUniversities = (int)$db->query('SELECT COUNT(*) FROM universities WHERE reviewed = 0')->fetchColumn();
$lang = echoo_lang();

/** UTC time from MySQL → "19 December 2026, 18:40" / "19 dhjetor 2026, 18:40" in local time (Java 3). */
function ap_local_time(string $utc): string
{
    return echoo_format_datetime((new DateTimeImmutable($utc, new DateTimeZone('UTC')))->format(DATE_ATOM));
}

/** A date only: "19 Dec 2026" / "19 dhj 2026" (the short month names array, Java 3). */
function ap_date(string $value): string
{
    $date = new DateTimeImmutable($value);
    $names = ECHOO_CALENDAR[echoo_lang()] ?? ECHOO_CALENDAR['en'];
    return $date->format('j') . ' ' . $names['short'][(int)$date->format('n') - 1] . ' ' . $date->format('Y');
}

/** "€12.50" / "12,50 €" or "—" for empty prices. */
function ap_price(mixed $value): string
{
    return $value === null ? '—' : echoo_format_money((float)$value);
}

/** Builds a URL for this page with ?tab=… and extra query values. */
function ap_url(string $tab, array $extra = []): string
{
    return 'admin.php?' . http_build_query(['tab' => $tab] + $extra);
}

/** The hidden fields every form needs. */
function ap_form_fields(string $csrf, string $tab, string $action, string $id = ''): string
{
    return '<input type="hidden" name="csrf" value="' . echoo_h($csrf) . '">'
        . '<input type="hidden" name="tab" value="' . echoo_h($tab) . '">'
        . '<input type="hidden" name="action" value="' . echoo_h($action) . '">'
        . ($id !== '' ? '<input type="hidden" name="id" value="' . echoo_h($id) . '">' : '');
}

/** Short alias for the templates below: translate + escape. */
function ap_t(string $text, array $vars = []): string
{
    return echoo_h(echoo_t($text, $vars));
}

$changeNames = ['INSERT' => 'Added', 'UPDATE' => 'Edited', 'DELETE' => 'Deleted'];

if ($tab === 'overview') {
    $categories = echoo_build_state($admin)['categories'];
    $overview = echoo_admin_overview($categories);
    $latest = $db->query(
        "SELECT a.action, a.changed_at, COALESCE(a.title_after, a.title_before) AS title, u.name AS seller
         FROM audit_books a LEFT JOIN users u ON u.id = a.seller_id ORDER BY a.id DESC LIMIT 6"
    )->fetchAll();
}

if ($tab === 'orders') {
    // Status filter from a whitelist (Java 9), newest first.
    $statusFilter = $_GET['status'] ?? '';
    if (!in_array($statusFilter, ['Paid', 'Pending', 'Completed', 'Cancelled'], true)) {
        $statusFilter = '';
    }
    $stmt = $db->prepare(
        "SELECT o.*, b2.name AS buyer, s.name AS seller
         FROM orders o
         LEFT JOIN users b2 ON b2.id = o.buyer_id
         LEFT JOIN users s ON s.id = o.seller_id
         " . ($statusFilter === '' ? '' : 'WHERE o.status = :status') . "
         ORDER BY o.created_at DESC LIMIT 200"
    );
    $stmt->execute($statusFilter === '' ? [] : ['status' => $statusFilter]);
    $orders = $stmt->fetchAll();
}

if ($tab === 'history') {
    // Filter by change type (whitelist) and page number (FILTER_VALIDATE_INT).
    $filter = $_GET['change'] ?? '';
    if (!in_array($filter, ['INSERT', 'UPDATE', 'DELETE'], true)) {
        $filter = '';
    }
    $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'default' => 1]]);
    $perPage = 20;

    $where = $filter === '' ? '' : 'WHERE a.action = :action';
    $count = $db->prepare("SELECT COUNT(*) FROM audit_books a {$where}");
    $count->execute($filter === '' ? [] : ['action' => $filter]);
    $total = (int)$count->fetchColumn();
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $pages);

    $stmt = $db->prepare(
        "SELECT a.*, u.name AS seller FROM audit_books a
         LEFT JOIN users u ON u.id = a.seller_id
         {$where} ORDER BY a.id DESC LIMIT :limit OFFSET :offset"
    );
    if ($filter !== '') {
        $stmt->bindValue('action', $filter);
    }
    $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue('offset', ($page - 1) * $perPage, PDO::PARAM_INT);
    $stmt->execute();
    $history = $stmt->fetchAll();
}

if ($tab === 'users') {
    $users = $db->query(
        'SELECT u.id, u.name, u.email, u.role, u.university, u.joined, u.active, u.initials, u.color,
                COUNT(b.id) AS listings
         FROM users u LEFT JOIN books b ON b.seller_id = u.id
         GROUP BY u.id ORDER BY u.active ASC, u.joined DESC'
    )->fetchAll();
}

if ($tab === 'reports') {
    $reports = $db->query(
        'SELECT r.*, b.title, b.id AS book, u.name AS reporter
         FROM reports r JOIN books b ON b.id = r.book_id
         LEFT JOIN users u ON u.id = r.reporter_id
         ORDER BY r.resolved ASC, r.created_on DESC'
    )->fetchAll();
}

if ($tab === 'subjects') {
    $subjects = $db->query(
        'SELECT c.id, c.name, COUNT(b.id) AS books
         FROM categories c LEFT JOIN books b ON b.category_id = c.id
         GROUP BY c.id ORDER BY c.sort_order, c.name'
    )->fetchAll();
}

if ($tab === 'universities') {
    $universities = echoo_call('sp_university_list');   // Java 5: new ones first
}

/* ---------------------------------------------------------------------
 * 5. HTML
 * ------------------------------------------------------------------- */
$pageTitle = echoo_t($tabs[$tab]['label']) . ' · ' . echoo_t('Echoo admin');
$extraStyles = ['admin-page'];
$loadApp = false;
require __DIR__ . '/components/head.php';
?>
<div class="ap-shell">
  <aside class="ap-sidebar">
    <a class="ap-brand" href="./">echoo<span>.</span><small><?= ap_t('ADMIN') ?></small></a>
    <nav aria-label="<?= ap_t('Admin sections') ?>">
<?php foreach ($tabs as $key => $item): ?>
      <a href="<?= echoo_h(ap_url($key)) ?>" class="<?= $key === $tab ? 'active' : '' ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?>>
        <i class="bi <?= echoo_h($item['icon']) ?>"></i> <?= ap_t($item['label']) ?>
<?php if ($key === 'reports' && $openReports > 0): ?>
        <span class="ap-badge"><?= $openReports ?></span>
<?php elseif ($key === 'universities' && $newUniversities > 0): ?>
        <span class="ap-badge" title="<?= ap_t('New universities to check') ?>"><?= $newUniversities ?></span>
<?php endif; ?>
      </a>
<?php endforeach; ?>
    </nav>
    <div class="ap-sidebar-bottom">
      <form method="post" class="ap-prefs" aria-label="<?= ap_t('Language and theme') ?>">
        <?= ap_form_fields($csrf, $tab, 'prefs') ?>
        <button type="submit" name="lang" value="<?= $lang === 'sq' ? 'en' : 'sq' ?>" title="<?= ap_t('Switch language (English / Albanian)') ?>"><i class="bi bi-translate"></i> <?= $lang === 'sq' ? 'English' : 'Shqip' ?></button>
        <button type="submit" name="theme" value="<?= echoo_theme() === 'dark' ? 'light' : 'dark' ?>" title="<?= ap_t('Switch between light and dark mode') ?>"><i class="bi <?= echoo_theme() === 'dark' ? 'bi-sun' : 'bi-moon-stars' ?>"></i></button>
      </form>
      <a href="./#/admin"><i class="bi bi-speedometer2"></i> <?= ap_t('Quick dashboard') ?></a>
      <a href="./"><i class="bi bi-arrow-left"></i> <?= ap_t('Back to Echoo') ?></a>
      <span><?= ap_t('Signed in as {name}', ['name' => $admin['name']]) ?></span>
    </div>
  </aside>

  <main class="ap-main">
    <nav class="ap-breadcrumb" aria-label="<?= ap_t('Breadcrumb') ?>">
      <a href="./">Echoo</a> <span>›</span> <a href="admin.php"><?= ap_t('Admin') ?></a> <span>›</span> <b aria-current="page"><?= ap_t($tabs[$tab]['label']) ?></b>
    </nav>
    <h1><?= ap_t($tabs[$tab]['label']) ?></h1>

<?php if ($flash !== null): ?>
    <p class="ap-flash ap-flash-<?= $flash['type'] === 'ok' ? 'ok' : 'error' ?>" role="status"><?= echoo_h($flash['text']) ?></p>
<?php endif; ?>

<?php if ($tab === 'overview'): ?>
    <p class="ap-lead"><?= ap_t('Today is {date}. Here is how the marketplace is doing.', ['date' => mb_convert_case(mb_strtolower($overview['dateLabel']), MB_CASE_TITLE)]) ?></p>
    <div class="ap-stats">
      <div><b><?= $stats['users_total'] ?></b><span><?= ap_t('Active accounts') ?></span></div>
      <div><b><?= $stats['books_available'] ?></b><span><?= ap_t('Books for sale') ?></span></div>
      <div><b><?= $stats['orders_total'] ?? 0 ?></b><span><?= ap_t('Orders placed') ?></span></div>
      <div><b><?= echoo_h(echoo_format_money((float)($stats['revenue_total'] ?? 0))) ?></b><span><?= ap_t('Demo payments') ?></span></div>
      <div><b><?= $stats['books_sold'] ?></b><span><?= ap_t('Books sold') ?></span></div>
      <div><b><?= $stats['reports_open'] ?></b><span><?= ap_t('Open reports') ?></span></div>
    </div>

    <section class="ap-panel">
      <h2><?= ap_t('Last 7 days') ?></h2>
      <div class="ap-bars">
<?php foreach ($overview['activity'] as $day): ?>
        <div title="<?= ap_t('{date}: {listed} new, {sold} sold', ['date' => $day['date'], 'listed' => $day['listed'], 'sold' => $day['sold']]) ?>">
          <span class="ap-bar-pair"><i style="height:<?= (int)$day['listedPct'] ?>%"></i><i class="sold" style="height:<?= (int)$day['soldPct'] ?>%"></i></span>
          <small><?= echoo_h($day['day']) ?></small>
          <small class="ap-muted"><?= $day['listed'] ?> / <?= $day['sold'] ?></small>
        </div>
<?php endforeach; ?>
      </div>
      <p class="ap-legend"><i></i> <?= ap_t('new listings') ?> <i class="sold"></i> <?= ap_t('books sold') ?></p>
    </section>

    <section class="ap-panel">
      <h2><?= ap_t('Latest changes') ?> <a class="ap-link" href="<?= echoo_h(ap_url('history')) ?>"><?= ap_t('See all history') ?> →</a></h2>
      <ul class="ap-feed">
<?php foreach ($latest as $row): ?>
        <li><span class="ap-chip ap-chip-<?= strtolower($row['action']) ?>"><?= ap_t($changeNames[$row['action']] ?? $row['action']) ?></span>
          <b><?= echoo_h($row['title'] ?? '—') ?></b> <span class="ap-muted"><?= ap_t('by {author}', ['author' => $row['seller'] ?? echoo_t('removed student')]) ?> · <?= echoo_h(ap_local_time($row['changed_at'])) ?></span></li>
<?php endforeach; ?>
      </ul>
    </section>
<?php endif; ?>

<?php if ($tab === 'orders'): ?>
    <p class="ap-lead"><?= ap_t('Every order placed on Echoo. Payments are a demo: only the card brand and the last 4 digits are stored, and the buyer’s contact details are encrypted.') ?></p>
    <div class="ap-filters" role="group" aria-label="<?= ap_t('Filter by status') ?>">
<?php foreach (['' => 'All orders', 'Paid' => 'Paid', 'Pending' => 'Pending', 'Completed' => 'Completed', 'Cancelled' => 'Cancelled'] as $value => $label): ?>
      <a class="<?= $value === $statusFilter ? 'active' : '' ?>" href="<?= echoo_h(ap_url('orders', $value === '' ? [] : ['status' => $value])) ?>"><?= ap_t($label) ?></a>
<?php endforeach; ?>
      <span class="ap-muted"><?= ap_t(count($orders) === 1 ? '{n} order' : '{n} orders', ['n' => count($orders)]) ?></span>
    </div>
    <div class="ap-table-wrap">
      <table class="ap-table">
        <thead><tr><th><?= ap_t('Order') ?></th><th><?= ap_t('Book') ?></th><th><?= ap_t('Buyer') ?></th><th><?= ap_t('Seller') ?></th><th><?= ap_t('Total') ?></th><th><?= ap_t('Payment') ?></th><th><?= ap_t('Status') ?></th><th></th></tr></thead>
        <tbody>
<?php if ($orders === []): ?>
          <tr><td colspan="8" class="ap-muted"><?= ap_t('No orders yet.') ?></td></tr>
<?php endif; ?>
<?php foreach ($orders as $order): ?>
          <tr>
            <td class="ap-nowrap"><b><?= echoo_h($order['reference']) ?></b><br><small class="ap-muted"><?= echoo_h(ap_local_time($order['created_at'])) ?></small></td>
            <td><?= echoo_h($order['book_title']) ?><br><small class="ap-muted"><?= ap_t($order['fulfillment'] === 'delivery' ? 'Delivery' : 'Pickup') ?></small></td>
            <td><?= echoo_h($order['buyer'] ?? echoo_t('removed student')) ?></td>
            <td><?= echoo_h($order['seller'] ?? echoo_t('removed student')) ?></td>
            <td class="ap-nowrap"><b><?= echoo_h(ap_price($order['total'])) ?></b></td>
            <td class="ap-nowrap"><?= $order['payment_method'] === 'card' ? echoo_h(($order['card_brand'] ?: echoo_t('Card')) . ' •••• ' . $order['card_last4']) : ap_t('Cash at pickup') ?></td>
            <td><span class="ap-chip ap-chip-order-<?= strtolower($order['status']) ?>"><?= ap_t($order['status']) ?></span></td>
            <td><div class="ap-actions"><a class="ap-btn" href="api/receipt.php?ref=<?= echoo_h(urlencode($order['reference'])) ?>" download><i class="bi bi-file-earmark-pdf"></i> <?= ap_t('Receipt (PDF)') ?></a></div></td>
          </tr>
<?php endforeach; ?>
        </tbody>
      </table>
    </div>
<?php endif; ?>

<?php if ($tab === 'history'): ?>
    <p class="ap-lead"><?= ap_t('Every listing that was added, edited or deleted. MySQL triggers write this automatically — even deleted listings keep their last state here.') ?></p>
    <div class="ap-filters" role="group" aria-label="<?= ap_t('Filter by change') ?>">
<?php foreach (['' => 'All changes'] + $changeNames as $value => $label): ?>
      <a class="<?= $value === $filter ? 'active' : '' ?>" href="<?= echoo_h(ap_url('history', $value === '' ? [] : ['change' => $value])) ?>"><?= ap_t($label) ?></a>
<?php endforeach; ?>
      <span class="ap-muted"><?= ap_t($total === 1 ? '{n} change' : '{n} changes', ['n' => $total]) ?></span>
    </div>
    <div class="ap-table-wrap">
      <table class="ap-table">
        <thead><tr><th><?= ap_t('When') ?></th><th><?= ap_t('Change') ?></th><th><?= ap_t('Listing') ?></th><th><?= ap_t('Price') ?></th><th><?= ap_t('Status') ?></th><th><?= ap_t('Seller') ?></th></tr></thead>
        <tbody>
<?php if ($history === []): ?>
          <tr><td colspan="6" class="ap-muted"><?= ap_t('No changes yet.') ?></td></tr>
<?php endif; ?>
<?php foreach ($history as $row): ?>
<?php
    $title = $row['title_after'] ?? $row['title_before'] ?? '—';
    $renamed = $row['action'] === 'UPDATE' && $row['title_before'] !== $row['title_after'];
    $priceChanged = $row['action'] === 'UPDATE' && $row['price_before'] !== $row['price_after'];
    $statusChanged = $row['action'] === 'UPDATE' && $row['status_before'] !== $row['status_after'];
    $statusText = static fn(?string $s): string => $s === null ? '—' : echoo_h(echoo_t($s));
?>
          <tr>
            <td class="ap-nowrap"><?= echoo_h(ap_local_time($row['changed_at'])) ?></td>
            <td><span class="ap-chip ap-chip-<?= strtolower($row['action']) ?>"><?= ap_t($changeNames[$row['action']]) ?></span></td>
            <td><b><?= echoo_h($title) ?></b><?php if ($renamed): ?><br><small class="ap-muted"><?= ap_t('was “{title}”', ['title' => $row['title_before']]) ?></small><?php endif; ?></td>
            <td class="ap-nowrap"><?= $priceChanged ? echoo_h(ap_price($row['price_before'])) . ' → <b>' . echoo_h(ap_price($row['price_after'])) . '</b>' : echoo_h(ap_price($row['price_after'] ?? $row['price_before'])) ?></td>
            <td class="ap-nowrap"><?= $statusChanged ? $statusText($row['status_before']) . ' → <b>' . $statusText($row['status_after']) . '</b>' : $statusText($row['status_after'] ?? $row['status_before']) ?></td>
            <td><?= echoo_h($row['seller'] ?? echoo_t('removed student')) ?></td>
          </tr>
<?php endforeach; ?>
        </tbody>
      </table>
    </div>
<?php if ($pages > 1): ?>
    <nav class="ap-pages" aria-label="<?= ap_t('Pages') ?>">
<?php for ($n = 1; $n <= $pages; $n++): ?>
      <a class="<?= $n === $page ? 'active' : '' ?>" href="<?= echoo_h(ap_url('history', array_filter(['change' => $filter, 'page' => $n]))) ?>"<?= $n === $page ? ' aria-current="page"' : '' ?>><?= $n ?></a>
<?php endfor; ?>
    </nav>
<?php endif; ?>
<?php endif; ?>

<?php if ($tab === 'users'): ?>
    <p class="ap-lead"><?= ap_t('Blocking a student logs them out, stops them from logging in, and hides their listings. Unblocking brings everything back.') ?></p>
    <div class="ap-table-wrap">
      <table class="ap-table">
        <thead><tr><th><?= ap_t('Student') ?></th><th><?= ap_t('Role') ?></th><th><?= ap_t('University') ?></th><th><?= ap_t('Listings') ?></th><th><?= ap_t('Joined') ?></th><th><?= ap_t('Status') ?></th><th></th></tr></thead>
        <tbody>
<?php foreach ($users as $user): ?>
          <tr class="<?= (int)$user['active'] === 1 ? '' : 'ap-blocked' ?>">
            <td><span class="ap-avatar ap-avatar-<?= echoo_h($user['color']) ?>"><?= echoo_h($user['initials']) ?></span>
              <b><?= echoo_h($user['name']) ?></b><br><small class="ap-muted"><?= echoo_h($user['email']) ?></small></td>
            <td><?= echoo_h(mb_convert_case(echoo_t(echoo_role($user['role'])), MB_CASE_TITLE)) ?></td>
            <td><?= echoo_h($user['university'] ?: '—') ?></td>
            <td><?= (int)$user['listings'] ?></td>
            <td class="ap-nowrap"><?= echoo_h(ap_date($user['joined'])) ?></td>
            <td><?= (int)$user['active'] === 1 ? '<span class="ap-chip ap-chip-insert">' . ap_t('Active') . '</span>' : '<span class="ap-chip ap-chip-delete">' . ap_t('Blocked') . '</span>' ?></td>
            <td><div class="ap-actions">
<?php if ($user['role'] !== 'admin'): ?>
              <form method="post">
                <?= ap_form_fields($csrf, 'users', (int)$user['active'] === 1 ? 'block_user' : 'unblock_user', $user['id']) ?>
                <button type="submit" class="<?= (int)$user['active'] === 1 ? 'ap-btn-danger' : 'ap-btn' ?>"><?= (int)$user['active'] === 1 ? ap_t('Block') : ap_t('Unblock') ?></button>
              </form>
<?php endif; ?>
            </div></td>
          </tr>
<?php endforeach; ?>
        </tbody>
      </table>
    </div>
<?php endif; ?>

<?php if ($tab === 'reports'): ?>
    <p class="ap-lead"><?= ap_t('Listings someone flagged for review. Resolve a report when the listing is fine, or remove the listing.') ?></p>
<?php if ($reports === []): ?>
    <p class="ap-empty"><i class="bi bi-check-circle"></i> <?= ap_t('No reports. The shelf is looking good.') ?></p>
<?php endif; ?>
<?php foreach ($reports as $report): ?>
    <article class="ap-report <?= (int)$report['resolved'] === 1 ? 'ap-report-done' : '' ?>">
      <div>
        <a href="./#/book/<?= echoo_h($report['book']) ?>"><b><?= echoo_h($report['title']) ?></b></a>
        <p>“<?= echoo_h($report['reason']) ?>”</p>
        <small class="ap-muted"><?= ap_t('Reported by {name} on {date}', ['name' => $report['reporter'] ?? echoo_t('a removed student'), 'date' => ap_date($report['created_on'])]) ?></small>
      </div>
<?php if ((int)$report['resolved'] === 0): ?>
      <div class="ap-actions">
        <form method="post"><?= ap_form_fields($csrf, 'reports', 'resolve_report', $report['id']) ?><button type="submit" class="ap-btn"><?= ap_t('Resolve') ?></button></form>
        <form method="post" onsubmit="return confirm(<?= echoo_h(json_encode(echoo_t('Remove this listing from Echoo?'), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)) ?>)"><?= ap_form_fields($csrf, 'reports', 'delete_book', $report['book']) ?><button type="submit" class="ap-btn-danger"><?= ap_t('Remove listing') ?></button></form>
      </div>
<?php else: ?>
      <span class="ap-chip ap-chip-insert"><?= ap_t('Resolved') ?></span>
<?php endif; ?>
    </article>
<?php endforeach; ?>
<?php endif; ?>

<?php if ($tab === 'subjects'): ?>
    <p class="ap-lead"><?= ap_t('Subjects appear in the book form, the filters and the Categories page. Removing one moves its books to “Other subjects”.') ?></p>
    <form method="post" class="ap-add">
      <?= ap_form_fields($csrf, 'subjects', 'add_subject') ?>
      <label for="subject-name"><?= ap_t('New subject') ?></label>
      <input id="subject-name" name="name" maxlength="80" required placeholder="<?= ap_t('e.g. Philosophy') ?>">
      <button type="submit" class="ap-btn"><?= ap_t('Add subject') ?></button>
    </form>
    <div class="ap-table-wrap">
      <table class="ap-table">
        <thead><tr><th><?= ap_t('Subject') ?></th><th><?= ap_t('Books') ?></th><th></th></tr></thead>
        <tbody>
<?php foreach ($subjects as $subject): ?>
          <tr>
            <td><b><?= ap_t($subject['name']) ?></b></td>
            <td><?= (int)$subject['books'] ?></td>
            <td><div class="ap-actions">
<?php if ($subject['id'] !== 'other'): ?>
              <form method="post" onsubmit="return confirm(<?= echoo_h(json_encode(echoo_t('Remove this subject? Its books move to Other subjects.'), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)) ?>)">
                <?= ap_form_fields($csrf, 'subjects', 'delete_subject', $subject['id']) ?>
                <button type="submit" class="ap-btn-danger"><?= ap_t('Remove') ?></button>
              </form>
<?php endif; ?>
            </div></td>
          </tr>
<?php endforeach; ?>
        </tbody>
      </table>
    </div>
<?php endif; ?>

<?php if ($tab === 'universities'): ?>
    <p class="ap-lead"><?= ap_t('Students pick their university or school from this list in the book, sign-up and profile forms. When a seller types one that is not on it, it shows up here as new: keep it, fix the spelling, or merge it into the right one. Renaming updates every book and profile that uses it.') ?></p>
    <form method="post" class="ap-add">
      <?= ap_form_fields($csrf, 'universities', 'add_university') ?>
      <label for="university-name"><?= ap_t('New university or school') ?></label>
      <input id="university-name" name="name" maxlength="150" required placeholder="<?= ap_t('e.g. University of Prishtina') ?>">
      <button type="submit" class="ap-btn"><?= ap_t('Add university') ?></button>
    </form>
    <datalist id="ap-university-names">
<?php foreach ($universities as $row): ?>
      <option value="<?= echoo_h($row['name']) ?>"></option>
<?php endforeach; ?>
    </datalist>
    <div class="ap-table-wrap">
      <table class="ap-table ap-universities">
        <thead><tr><th><?= ap_t('University') ?></th><th><?= ap_t('Books') ?></th><th><?= ap_t('Students') ?></th><th></th></tr></thead>
        <tbody>
<?php if ($universities === []): ?>
          <tr><td colspan="4" class="ap-muted"><?= ap_t('No universities yet.') ?></td></tr>
<?php endif; ?>
<?php foreach ($universities as $row): ?>
<?php $isNew = (int)$row['reviewed'] === 0; $rowId = (string)(int)$row['id']; ?>
          <tr class="<?= $isNew ? 'ap-row-new' : '' ?>">
            <td><b><?= echoo_h($row['name']) ?></b>
<?php if ($isNew): ?>
              <span class="ap-chip ap-chip-new"><?= ap_t('To check') ?></span><br>
              <small class="ap-muted"><?= ap_t('Typed by {name} on {date}', ['name' => $row['added_by_name'] ?? echoo_t('a removed student'), 'date' => ap_date((string)$row['created_at'])]) ?></small>
<?php endif; ?>
            </td>
            <td><?= (int)$row['books'] ?></td>
            <td><?= (int)$row['students'] ?></td>
            <td><div class="ap-actions">
<?php if ($isNew): ?>
              <form method="post"><?= ap_form_fields($csrf, 'universities', 'approve_university', $rowId) ?><button type="submit" class="ap-btn"><?= ap_t('Keep') ?></button></form>
<?php endif; ?>
              <details class="ap-rename">
                <summary><?= ap_t('Rename or merge') ?></summary>
                <form method="post">
                  <?= ap_form_fields($csrf, 'universities', 'rename_university', $rowId) ?>
                  <input name="name" maxlength="150" required value="<?= echoo_h($row['name']) ?>" list="ap-university-names" aria-label="<?= ap_t('New name for {name}', ['name' => $row['name']]) ?>">
                  <button type="submit" class="ap-btn"><?= ap_t('Save') ?></button>
                  <small class="ap-muted"><?= ap_t('Choose a name that is already on the list to merge the two.') ?></small>
                </form>
              </details>
<?php if ((int)$row['books'] === 0): ?>
              <form method="post" onsubmit="return confirm(<?= echoo_h(json_encode(echoo_t('Remove this university from the list?'), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)) ?>)">
                <?= ap_form_fields($csrf, 'universities', 'delete_university', $rowId) ?>
                <button type="submit" class="ap-btn-danger"><?= ap_t('Remove') ?></button>
              </form>
<?php endif; ?>
            </div></td>
          </tr>
<?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="ap-muted ap-note"><?= ap_t('A university can be removed once no book uses it. Until then, rename it or merge it into another one.') ?></p>
<?php endif; ?>
  </main>
</div>
<?php require __DIR__ . '/components/footer.php'; ?>
