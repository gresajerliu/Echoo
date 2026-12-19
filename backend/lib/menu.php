<?php
/**
 * =====================================================================
 * ECHOO · backend/lib/menu.php — who may use which action
 * ---------------------------------------------------------------------
 * WHAT:  Pure functions (no database, no session) that answer:
 *          * may this role use this audience?          echoo_role_allows()
 *          * which actions can this role use?          echoo_actions_for_role()
 *          * the same list grouped for a menu/site map echoo_menu_groups()
 * WHY:   The router uses echoo_role_allows() for the real security check.
 *        The frontend receives echoo_actions_for_role() as
 *        state.allowedActions, so it can show only the buttons that will
 *        work — but the server still checks every request on its own.
 * COURSE: Java 11 (menu-tools.php: awd_menu_filtruar() filters items by
 *        audience public/guest/auth/admin; awd_menu_grupe() groups them by
 *        section; "hiding links is not authorisation").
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
        'auth'   => $role !== null,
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
