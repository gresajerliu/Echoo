<?php
/**
 * =====================================================================
 * ECHOO · admin.php — the admin page (plain PHP, no JavaScript needed)
 * ---------------------------------------------------------------------
 * WHAT:  One page with five tabs, chosen with ?tab=…
 *          overview  → numbers from sp_marketplace_stats + last 7 days
 *          history   → every listing change written by the triggers
 *                      (audit_books), filterable, 20 per page
 *          users     → all students, their listing count, block/unblock
 *          reports   → open + resolved reports, "Resolve" / "Remove listing"
 *          subjects  → add / remove subjects
 *        Every change is a normal HTML <form method="post"> with a hidden
 *        CSRF token. After a change the page redirects (POST → redirect →
 *        GET) so refreshing never sends the form twice.
 * WHY:   The JavaScript dashboard (#/admin) is for quick moderation. This
 *        page is the classic server-side admin from the course: the
 *        admin check happens in PHP BEFORE any HTML is sent, so a
 *        non-admin never receives a single byte of the admin page.
 * COURSE: Java 2 (require components/head.php + footer.php), Java 3
 *        (arrays, foreach, dates in local time), Java 5 (PDO, CALL
 *        procedures), Java 6 (audit history from triggers), Java 8
 *        (session, role check like awd_kerko_admin(), CSRF, flash message
 *        in $_SESSION), Java 9 (filter_input-style checks of ?tab, ?page,
 *        ?action), Java 10 (try/catch → friendly message), Java 11 (menu
 *        built from an array, active item with aria-current, breadcrumb),
 *        Java 12 (status codes 303 redirect / 403 forbidden).
 * CONNECTS TO: backend/bootstrap.php, backend/lib/actions.php (re-uses
 *        echoo_action_* so the rules are the same as the API),
 *        components/head.php + footer.php, assets/css/admin-page.css.
 *        Linked from the JavaScript admin dashboard (#/admin).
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
    exit('The Echoo database is not reachable. Start MySQL in XAMPP and try again.');
}

if ($admin === null) {
    // Not logged in → go to the login page of the app (303 See Other).
    header('Location: ./#/login', true, 303);
    exit;
}
if ($admin['role'] !== 'admin') {
    http_response_code(403);
    $pageTitle = '403 — Admins only · Echoo';
    $extraStyles = ['admin-page'];
    $loadApp = false;
    require __DIR__ . '/components/head.php';
    echo '<main class="ap-denied"><h1>403</h1><p>This page is for Echoo admins only.</p><a href="./">Back to Echoo</a></main>';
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
    'history'  => ['label' => 'Listing history', 'icon' => 'bi-clock-history'],
    'users'    => ['label' => 'Students',        'icon' => 'bi-people'],
    'reports'  => ['label' => 'Reports',         'icon' => 'bi-flag'],
    'subjects' => ['label' => 'Subjects',        'icon' => 'bi-bookmarks'],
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
        exit('Your session expired. Go back, reload the page and try again.');
    }

    $action = (string)($_POST['action'] ?? '');
    $id = trim((string)($_POST['id'] ?? ''));
    $backTo = (string)($_POST['tab'] ?? 'overview');
    if (!isset($tabs[$backTo])) {
        $backTo = 'overview';
    }

    try {
        if ($action === 'block_user') {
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
        } else {
            $message = 'Unknown action.';
        }
        $_SESSION['flash'] = ['type' => 'ok', 'text' => $message];
    } catch (EchooHttpException $e) {
        // Planned errors (validation, "cannot block yourself"…) are safe to show.
        $_SESSION['flash'] = ['type' => 'error', 'text' => $e->getMessage()];
    } catch (Throwable $e) {
        echoo_log_error($e, 'admin-page');
        $_SESSION['flash'] = ['type' => 'error', 'text' => 'That did not work. Please try again.'];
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

/** UTC time from MySQL → "19 Dec 2026, 18:40" in local time (Java 3). */
function ap_local_time(string $utc): string
{
    $date = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    return $date->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('j M Y, H:i');
}

/** "€12" or "—" for empty prices. */
function ap_price(mixed $value): string
{
    return $value === null ? '—' : '€' . rtrim(rtrim(number_format((float)$value, 2), '0'), '.');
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

if ($tab === 'overview') {
    $categories = echoo_build_state($admin)['categories'];
    $overview = echoo_admin_overview($categories);
    $latest = $db->query(
        "SELECT a.action, a.changed_at, COALESCE(a.title_after, a.title_before) AS title, u.name AS seller
         FROM audit_books a LEFT JOIN users u ON u.id = a.seller_id ORDER BY a.id DESC LIMIT 6"
    )->fetchAll();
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

/* ---------------------------------------------------------------------
 * 5. HTML
 * ------------------------------------------------------------------- */
$pageTitle = $tabs[$tab]['label'] . ' · Echoo admin';
$extraStyles = ['admin-page'];
$loadApp = false;
require __DIR__ . '/components/head.php';
?>
<div class="ap-shell">
  <aside class="ap-sidebar">
    <a class="ap-brand" href="./">echoo<span>.</span><small>ADMIN</small></a>
    <nav aria-label="Admin sections">
<?php foreach ($tabs as $key => $item): ?>
      <a href="<?= echoo_h(ap_url($key)) ?>" class="<?= $key === $tab ? 'active' : '' ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?>>
        <i class="bi <?= echoo_h($item['icon']) ?>"></i> <?= echoo_h($item['label']) ?>
<?php if ($key === 'reports' && $openReports > 0): ?>
        <span class="ap-badge"><?= $openReports ?></span>
<?php endif; ?>
      </a>
<?php endforeach; ?>
    </nav>
    <div class="ap-sidebar-bottom">
      <a href="./#/admin"><i class="bi bi-speedometer2"></i> Quick dashboard</a>
      <a href="./"><i class="bi bi-arrow-left"></i> Back to Echoo</a>
      <span>Signed in as <?= echoo_h($admin['name']) ?></span>
    </div>
  </aside>

  <main class="ap-main">
    <nav class="ap-breadcrumb" aria-label="Breadcrumb">
      <a href="./">Echoo</a> <span>›</span> <a href="admin.php">Admin</a> <span>›</span> <b aria-current="page"><?= echoo_h($tabs[$tab]['label']) ?></b>
    </nav>
    <h1><?= echoo_h($tabs[$tab]['label']) ?></h1>

<?php if ($flash !== null): ?>
    <p class="ap-flash ap-flash-<?= $flash['type'] === 'ok' ? 'ok' : 'error' ?>" role="status"><?= echoo_h($flash['text']) ?></p>
<?php endif; ?>

<?php if ($tab === 'overview'): ?>
    <p class="ap-lead">Today is <?= echoo_h(ucwords(strtolower($overview['dateLabel']))) ?>. Here is how the marketplace is doing.</p>
    <div class="ap-stats">
      <div><b><?= $stats['users_total'] ?></b><span>Active accounts</span></div>
      <div><b><?= $stats['books_available'] ?></b><span>Books for sale</span></div>
      <div><b><?= $stats['books_sold'] ?></b><span>Books sold</span></div>
      <div><b><?= $stats['reports_open'] ?></b><span>Open reports</span></div>
    </div>

    <section class="ap-panel">
      <h2>Last 7 days</h2>
      <div class="ap-bars">
<?php foreach ($overview['activity'] as $day): ?>
        <div title="<?= echoo_h($day['date']) ?>: <?= $day['listed'] ?> new, <?= $day['sold'] ?> sold">
          <span class="ap-bar-pair"><i style="height:<?= (int)$day['listedPct'] ?>%"></i><i class="sold" style="height:<?= (int)$day['soldPct'] ?>%"></i></span>
          <small><?= echoo_h($day['day']) ?></small>
          <small class="ap-muted"><?= $day['listed'] ?> / <?= $day['sold'] ?></small>
        </div>
<?php endforeach; ?>
      </div>
      <p class="ap-legend"><i></i> new listings <i class="sold"></i> books sold</p>
    </section>

    <section class="ap-panel">
      <h2>Latest changes <a class="ap-link" href="<?= echoo_h(ap_url('history')) ?>">See all history →</a></h2>
      <ul class="ap-feed">
<?php foreach ($latest as $row): ?>
        <li><span class="ap-chip ap-chip-<?= strtolower($row['action']) ?>"><?= echoo_h($row['action']) ?></span>
          <b><?= echoo_h($row['title'] ?? '—') ?></b> <span class="ap-muted">by <?= echoo_h($row['seller'] ?? 'removed student') ?> · <?= echoo_h(ap_local_time($row['changed_at'])) ?></span></li>
<?php endforeach; ?>
      </ul>
    </section>
<?php endif; ?>

<?php if ($tab === 'history'): ?>
    <p class="ap-lead">Every listing that was added, edited or deleted. MySQL triggers write this automatically — even deleted listings keep their last state here.</p>
    <div class="ap-filters" role="group" aria-label="Filter by change">
<?php foreach (['' => 'All changes', 'INSERT' => 'Added', 'UPDATE' => 'Edited', 'DELETE' => 'Deleted'] as $value => $label): ?>
      <a class="<?= $value === $filter ? 'active' : '' ?>" href="<?= echoo_h(ap_url('history', $value === '' ? [] : ['change' => $value])) ?>"><?= echoo_h($label) ?></a>
<?php endforeach; ?>
      <span class="ap-muted"><?= $total ?> <?= $total === 1 ? 'change' : 'changes' ?></span>
    </div>
    <div class="ap-table-wrap">
      <table class="ap-table">
        <thead><tr><th>When</th><th>Change</th><th>Listing</th><th>Price</th><th>Status</th><th>Seller</th></tr></thead>
        <tbody>
<?php if ($history === []): ?>
          <tr><td colspan="6" class="ap-muted">No changes yet.</td></tr>
<?php endif; ?>
<?php foreach ($history as $row): ?>
<?php
    $title = $row['title_after'] ?? $row['title_before'] ?? '—';
    $renamed = $row['action'] === 'UPDATE' && $row['title_before'] !== $row['title_after'];
    $priceChanged = $row['action'] === 'UPDATE' && $row['price_before'] !== $row['price_after'];
    $statusChanged = $row['action'] === 'UPDATE' && $row['status_before'] !== $row['status_after'];
?>
          <tr>
            <td class="ap-nowrap"><?= echoo_h(ap_local_time($row['changed_at'])) ?></td>
            <td><span class="ap-chip ap-chip-<?= strtolower($row['action']) ?>"><?= echoo_h(['INSERT' => 'Added', 'UPDATE' => 'Edited', 'DELETE' => 'Deleted'][$row['action']]) ?></span></td>
            <td><b><?= echoo_h($title) ?></b><?php if ($renamed): ?><br><small class="ap-muted">was “<?= echoo_h($row['title_before']) ?>”</small><?php endif; ?></td>
            <td class="ap-nowrap"><?= $priceChanged ? echoo_h(ap_price($row['price_before'])) . ' → <b>' . echoo_h(ap_price($row['price_after'])) . '</b>' : echoo_h(ap_price($row['price_after'] ?? $row['price_before'])) ?></td>
            <td class="ap-nowrap"><?= $statusChanged ? echoo_h($row['status_before']) . ' → <b>' . echoo_h($row['status_after']) . '</b>' : echoo_h($row['status_after'] ?? $row['status_before'] ?? '—') ?></td>
            <td><?= echoo_h($row['seller'] ?? 'removed student') ?></td>
          </tr>
<?php endforeach; ?>
        </tbody>
      </table>
    </div>
<?php if ($pages > 1): ?>
    <nav class="ap-pages" aria-label="Pages">
<?php for ($n = 1; $n <= $pages; $n++): ?>
      <a class="<?= $n === $page ? 'active' : '' ?>" href="<?= echoo_h(ap_url('history', array_filter(['change' => $filter, 'page' => $n]))) ?>"<?= $n === $page ? ' aria-current="page"' : '' ?>><?= $n ?></a>
<?php endfor; ?>
    </nav>
<?php endif; ?>
<?php endif; ?>

<?php if ($tab === 'users'): ?>
    <p class="ap-lead">Blocking a student logs them out, stops them from logging in, and hides their listings. Unblocking brings everything back.</p>
    <div class="ap-table-wrap">
      <table class="ap-table">
        <thead><tr><th>Student</th><th>Role</th><th>University</th><th>Listings</th><th>Joined</th><th>Status</th><th></th></tr></thead>
        <tbody>
<?php foreach ($users as $user): ?>
          <tr class="<?= (int)$user['active'] === 1 ? '' : 'ap-blocked' ?>">
            <td><span class="ap-avatar ap-avatar-<?= echoo_h($user['color']) ?>"><?= echoo_h($user['initials']) ?></span>
              <b><?= echoo_h($user['name']) ?></b><br><small class="ap-muted"><?= echoo_h($user['email']) ?></small></td>
            <td><?= echoo_h(ucfirst($user['role'])) ?></td>
            <td><?= echoo_h($user['university'] ?: '—') ?></td>
            <td><?= (int)$user['listings'] ?></td>
            <td class="ap-nowrap"><?= echoo_h((new DateTimeImmutable($user['joined']))->format('j M Y')) ?></td>
            <td><?= (int)$user['active'] === 1 ? '<span class="ap-chip ap-chip-insert">Active</span>' : '<span class="ap-chip ap-chip-delete">Blocked</span>' ?></td>
            <td class="ap-actions">
<?php if ($user['role'] !== 'admin'): ?>
              <form method="post">
                <?= ap_form_fields($csrf, 'users', (int)$user['active'] === 1 ? 'block_user' : 'unblock_user', $user['id']) ?>
                <button type="submit" class="<?= (int)$user['active'] === 1 ? 'ap-btn-danger' : 'ap-btn' ?>"><?= (int)$user['active'] === 1 ? 'Block' : 'Unblock' ?></button>
              </form>
<?php endif; ?>
            </td>
          </tr>
<?php endforeach; ?>
        </tbody>
      </table>
    </div>
<?php endif; ?>

<?php if ($tab === 'reports'): ?>
    <p class="ap-lead">Listings someone flagged for review. Resolve a report when the listing is fine, or remove the listing.</p>
<?php if ($reports === []): ?>
    <p class="ap-empty"><i class="bi bi-check-circle"></i> No reports. The shelf is looking good.</p>
<?php endif; ?>
<?php foreach ($reports as $report): ?>
    <article class="ap-report <?= (int)$report['resolved'] === 1 ? 'ap-report-done' : '' ?>">
      <div>
        <a href="./#/book/<?= echoo_h($report['book']) ?>"><b><?= echoo_h($report['title']) ?></b></a>
        <p>“<?= echoo_h($report['reason']) ?>”</p>
        <small class="ap-muted">Reported by <?= echoo_h($report['reporter'] ?? 'a removed student') ?> on <?= echoo_h((new DateTimeImmutable($report['created_on']))->format('j M Y')) ?></small>
      </div>
<?php if ((int)$report['resolved'] === 0): ?>
      <div class="ap-actions">
        <form method="post"><?= ap_form_fields($csrf, 'reports', 'resolve_report', $report['id']) ?><button type="submit" class="ap-btn">Resolve</button></form>
        <form method="post" onsubmit="return confirm('Remove this listing from Echoo?')"><?= ap_form_fields($csrf, 'reports', 'delete_book', $report['book']) ?><button type="submit" class="ap-btn-danger">Remove listing</button></form>
      </div>
<?php else: ?>
      <span class="ap-chip ap-chip-insert">Resolved</span>
<?php endif; ?>
    </article>
<?php endforeach; ?>
<?php endif; ?>

<?php if ($tab === 'subjects'): ?>
    <p class="ap-lead">Subjects appear in the book form, the filters and the Categories page. Removing one moves its books to “Other subjects”.</p>
    <form method="post" class="ap-add">
      <?= ap_form_fields($csrf, 'subjects', 'add_subject') ?>
      <label for="subject-name">New subject</label>
      <input id="subject-name" name="name" maxlength="80" required placeholder="e.g. Philosophy">
      <button type="submit" class="ap-btn">Add subject</button>
    </form>
    <div class="ap-table-wrap">
      <table class="ap-table">
        <thead><tr><th>Subject</th><th>Books</th><th></th></tr></thead>
        <tbody>
<?php foreach ($subjects as $subject): ?>
          <tr>
            <td><b><?= echoo_h($subject['name']) ?></b></td>
            <td><?= (int)$subject['books'] ?></td>
            <td class="ap-actions">
<?php if ($subject['id'] !== 'other'): ?>
              <form method="post" onsubmit="return confirm('Remove this subject? Its books move to Other subjects.')">
                <?= ap_form_fields($csrf, 'subjects', 'delete_subject', $subject['id']) ?>
                <button type="submit" class="ap-btn-danger">Remove</button>
              </form>
<?php endif; ?>
            </td>
          </tr>
<?php endforeach; ?>
        </tbody>
      </table>
    </div>
<?php endif; ?>
  </main>
</div>
<?php require __DIR__ . '/components/footer.php'; ?>
