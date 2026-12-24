<?php
/**
 * =====================================================================
 * ECHOO · backend/routes.php — the ONE list of everything the API can do
 * ---------------------------------------------------------------------
 * WHAT:  Every action the frontend can call, with:
 *          method   → GET (only reads) or POST (changes something)
 *          audience → who may call it:
 *                       public = everyone, also visitors
 *                       guest  = only visitors (used by the site menu)
 *                       auth   = any logged-in student/admin
 *                       buyer  = logged-in with the buyer role
 *                       seller = logged-in with the seller role
 *                       admin  = admins only
 *          handler  → the PHP function in lib/actions.php that does it
 *          label    → human description (used in the menu list + tests)
 *          frontend → where in assets/js/main.js it is triggered
 * WHY:   One source of truth, exactly like navigimi.php in Java 11 was
 *        one source for the menu, the site map and the breadcrumbs. The
 *        router (api/index.php) reads THIS file to decide 401/403/404/405,
 *        so a button that is merely hidden in the UI can never be used
 *        to sneak past the rules: "hiding a link is NOT authorisation."
 * COURSE: Java 11 (navigimi.php + menu-tools.php: audience-filtered
 *        items), Java 8 (awd_kerko_kycje / awd_kerko_admin before any
 *        output), Java 12 (correct HTTP status for each failure).
 * CONNECTS TO: api/index.php (router), lib/menu.php (filters this list
 *        per role → state.allowedActions), lib/actions.php (handlers),
 *        tests/qa.php (checks every handler exists).
 * =====================================================================
 */
declare(strict_types=1);

return [
    // ---- reading -------------------------------------------------------
    'state'             => ['method' => 'GET',  'audience' => 'public', 'handler' => 'echoo_action_state',          'label' => 'Load the marketplace',      'frontend' => 'store.js loadState() on page load'],
    'books.search'      => ['method' => 'GET',  'audience' => 'public', 'handler' => 'echoo_action_books_search',   'label' => 'Search, filter and sort books', 'frontend' => 'main.js → #/explore (search box, filters, sort)'],
    'admin.audit'       => ['method' => 'GET',  'audience' => 'admin',  'handler' => 'echoo_action_admin_audit',    'label' => 'Listing change history',    'frontend' => 'admin dashboard (API only, e.g. for a report)'],
    'admin.stats'       => ['method' => 'GET',  'audience' => 'admin',  'handler' => 'echoo_action_admin_stats',    'label' => 'Marketplace statistics',    'frontend' => 'admin dashboard (API only)'],

    // ---- account -------------------------------------------------------
    'auth.login'        => ['method' => 'POST', 'audience' => 'public', 'handler' => 'echoo_action_login',          'label' => 'Log in',                    'frontend' => 'login form + demo buttons'],
    'auth.register'     => ['method' => 'POST', 'audience' => 'public', 'handler' => 'echoo_action_register',       'label' => 'Create account',            'frontend' => 'register form'],
    'auth.logout'       => ['method' => 'POST', 'audience' => 'auth',   'handler' => 'echoo_action_logout',         'label' => 'Log out',                   'frontend' => 'profile menu → Log out'],
    'profile.save'      => ['method' => 'POST', 'audience' => 'auth',   'handler' => 'echoo_action_profile_save',   'label' => 'Edit profile',              'frontend' => 'profile edit form'],
    'role.switch'       => ['method' => 'POST', 'audience' => 'auth',   'handler' => 'echoo_action_role_switch',    'label' => 'Switch buyer/seller',       'frontend' => 'dashboard switch + header "Sell"'],

    // ---- buying --------------------------------------------------------
    'book.view'         => ['method' => 'POST', 'audience' => 'auth',   'handler' => 'echoo_action_book_view',      'label' => 'Recently viewed',           'frontend' => 'opening #/book/<id>'],
    'favorite.toggle'   => ['method' => 'POST', 'audience' => 'auth',   'handler' => 'echoo_action_favorite_toggle','label' => 'Save to favorites',         'frontend' => 'heart buttons'],
    'order.create'      => ['method' => 'POST', 'audience' => 'auth',   'handler' => 'echoo_action_order_create',   'label' => 'Checkout (demo payment)',   'frontend' => 'checkout form #/checkout/<id>'],
    'order.status'      => ['method' => 'POST', 'audience' => 'auth',   'handler' => 'echoo_action_order_status',   'label' => 'Complete / cancel an order','frontend' => 'My orders → buttons'],
    'report.create'     => ['method' => 'POST', 'audience' => 'auth',   'handler' => 'echoo_action_report_create',  'label' => 'Report a listing',          'frontend' => 'book page → Report'],

    // ---- preferences (visitors too) -------------------------------------
    'prefs.save'        => ['method' => 'POST', 'audience' => 'public', 'handler' => 'echoo_action_prefs_save',     'label' => 'Language + light/dark mode','frontend' => 'header EN/SQ switch + sun/moon button'],

    // ---- selling -------------------------------------------------------
    'book.save'         => ['method' => 'POST', 'audience' => 'seller', 'handler' => 'echoo_action_book_save',      'label' => 'Add / edit a listing',      'frontend' => 'seller add/edit form'],
    'book.status'       => ['method' => 'POST', 'audience' => 'seller', 'handler' => 'echoo_action_book_status',    'label' => 'Change listing status',     'frontend' => 'status select + Sold toggle'],
    'book.delete'       => ['method' => 'POST', 'audience' => 'seller', 'handler' => 'echoo_action_book_delete',    'label' => 'Delete a listing',          'frontend' => 'My listings → Delete'],

    // ---- admin ---------------------------------------------------------
    'report.resolve'    => ['method' => 'POST', 'audience' => 'admin',  'handler' => 'echoo_action_report_resolve', 'label' => 'Resolve a report',          'frontend' => 'admin → Reports'],
    'admin.book.delete' => ['method' => 'POST', 'audience' => 'admin',  'handler' => 'echoo_action_admin_book_delete','label' => 'Remove any listing',      'frontend' => 'admin → Listings'],
    'admin.user.delete' => ['method' => 'POST', 'audience' => 'admin',  'handler' => 'echoo_action_admin_user_delete','label' => 'Remove a student',        'frontend' => 'admin → Users'],
    'category.add'      => ['method' => 'POST', 'audience' => 'admin',  'handler' => 'echoo_action_category_add',   'label' => 'Add a subject',             'frontend' => 'admin → Subjects'],
    'category.edit'     => ['method' => 'POST', 'audience' => 'admin',  'handler' => 'echoo_action_category_edit',  'label' => 'Rename a subject',          'frontend' => 'admin → Subjects'],
    'category.delete'   => ['method' => 'POST', 'audience' => 'admin',  'handler' => 'echoo_action_category_delete','label' => 'Remove a subject',          'frontend' => 'admin → Subjects'],
    'university.add'    => ['method' => 'POST', 'audience' => 'admin',  'handler' => 'echoo_action_university_add',    'label' => 'Add a university',           'frontend' => 'admin → Universities'],
    'university.approve'=> ['method' => 'POST', 'audience' => 'admin',  'handler' => 'echoo_action_university_approve','label' => 'Keep a university a seller typed', 'frontend' => 'admin → Universities'],
    'university.rename' => ['method' => 'POST', 'audience' => 'admin',  'handler' => 'echoo_action_university_rename', 'label' => 'Rename or merge a university','frontend' => 'admin → Universities'],
    'university.delete' => ['method' => 'POST', 'audience' => 'admin',  'handler' => 'echoo_action_university_delete', 'label' => 'Remove a university',        'frontend' => 'admin → Universities'],
];
