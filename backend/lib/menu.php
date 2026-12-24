<?php
/**
 * =====================================================================
 * ECHOO · backend/lib/menu.php — who may use which action
 * ---------------------------------------------------------------------
 * WHAT:  Pure functions (no database, no session) that answer:
 *          * may this role use this audience?          echoo_role_allows()
 *          * which actions can this role use?          echoo_actions_for_role()
 *          * the same list grouped for a menu/site map echoo_menu_groups()
 *          * the site's navigation for this role        echoo_site_menu()
 * WHY:   The router uses echoo_role_allows() for the real security check.
 *        The frontend receives echoo_actions_for_role() as
 *        state.allowedActions, so it can show only the buttons that will
 *        work — but the server still checks every request on its own.
 *        echoo_site_menu() is the ONE list of links in the dashboard
 *        sidebar, the profile menu and the mobile menu: PHP filters it by
 *        role and translates the labels, views.js only draws state.menu.
 * COURSE: Java 11 (menu-tools.php: awd_menu_filtruar() filters items by
 *        audience public/guest/auth/admin; awd_menu_grupe() groups them by
 *        section; navigimi.php: one array drives every menu; "hiding links
 *        is not authorisation").
 * CONNECTS TO: routes.php (the items), api/index.php (security check),
 *        repository.php (state.allowedActions), tests/qa.php (unit tests).
 * =====================================================================
 */
declare(strict_types=1);

/**
 * $role is null for a visitor, otherwise 'buyer' | 'seller' | 'admin'.
 * Admins may do everything a seller can (moderation of any listing is
 * done through the separate admin.* actions).
 */
function echoo_role_allows(?string $role, string $audience): bool
{
    return match ($audience) {
        'public' => true,
        'guest'  => $role === null,          // only visitors (Log in, Create account)
        'auth'   => $role !== null,
        'buyer'  => $role === 'buyer',
        'seller' => $role === 'seller',
        'admin'  => $role === 'admin',
        default  => false, // unknown audience → deny (fail closed)
    };
}

/** Names of the actions this role may call, e.g. ['state','auth.login',...]. */
function echoo_actions_for_role(array $routes, ?string $role): array
{
    $allowed = array_filter(
        $routes,
        static fn(array $route): bool => echoo_role_allows($role, (string)($route['audience'] ?? ''))
    );
    return array_keys($allowed);
}

/** Groups routes by audience for a readable list (Java 11 site map). */
function echoo_menu_groups(array $routes, ?string $role): array
{
    $groups = [];
    foreach ($routes as $name => $route) {
        if (echoo_role_allows($role, (string)$route['audience'])) {
            $groups[(string)$route['audience']][] = ['action' => $name, 'label' => (string)$route['label']];
        }
    }
    return $groups;
}

/**
 * The site navigation — Java 11 "dynamic menu". Every link the logged-in
 * areas show is listed ONCE here with:
 *   id, label (English; translated below), route, icon,
 *   audience (who may see it) and groups (where it appears):
 *     sidebar → the dashboard sidebar   account → the avatar menu
 *     mobile  → the phone menu
 * The result is filtered for $role, translated with echoo_t() and sent as
 * state.menu. Changing the menu = changing this array, nothing else.
 */
function echoo_site_menu(?string $role): array
{
    $dashboard = match ($role) {
        'admin'  => '#/admin',
        'seller' => '#/seller',
        default  => '#/buyer',
    };
    $items = [
        // id            label               route                      icon                    audience  groups
        ['dashboard',    'Dashboard',        $dashboard,                'bi-grid',              'auth',   ['sidebar', 'account', 'mobile']],
        ['explore',      'Explore books',    '#/explore',               'bi-search',            'buyer',  ['sidebar']],
        ['explore-all',  'Explore books',    '#/explore',               'bi-search',            'public', ['mobile']],
        ['subjects',     'Subjects',         '#/categories',            'bi-bookmarks',         'public', ['mobile']],
        ['universities', 'University books', '#/explore?university=1',  'bi-building',          'public', ['mobile']],
        ['listings',     'My listings',      '#/seller/listings',       'bi-journals',          'seller', ['sidebar', 'account', 'mobile']],
        ['add',          'Add a book',       '#/seller/add',            'bi-plus-circle',       'seller', ['sidebar']],
        ['favorites',    'Favorites',        '#/favorites',             'bi-bookmark-heart',    'auth',   ['sidebar', 'mobile']],
        ['orders',       'My orders',        '#/orders',                'bi-bag-check',         'auth',   ['sidebar', 'account', 'mobile']],
        ['profile',      'My profile',       '#/profile',               'bi-person',            'auth',   ['sidebar', 'account', 'mobile']],
        ['admin-page',   'Admin console',    'admin.php',               'bi-shield-lock',       'admin',  ['account', 'mobile']],
        ['how',          'How it works',     '#/how-it-works',          'bi-signpost-split',    'public', ['mobile']],
        ['login',        'Log in',           '#/login',                 'bi-box-arrow-in-right','guest',  ['mobile']],
        ['register',     'Create account',   '#/account-type',          'bi-person-plus',       'guest',  ['mobile']],
    ];
    $menu = [];
    foreach ($items as [$id, $label, $route, $icon, $audience, $groups]) {
        if ($role === 'seller' && $id === 'favorites') {
            $groups = ['mobile'];            // sellers keep their sidebar for the shop
        }
        if (echoo_role_allows($role, $audience)) {
            $menu[] = ['id' => $id, 'label' => echoo_t($label), 'route' => $route, 'icon' => $icon, 'groups' => $groups];
        }
    }
    return $menu;
}