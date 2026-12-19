<?php
/**
 * =====================================================================
 * ECHOO · backend/bootstrap.php — loads the whole backend
 * ---------------------------------------------------------------------
 * WHAT:  Loads the configuration and every library file in the right
 *        order, sets the time zone, and switches on the error handlers.
 * WHY:   Every public entry point (api/index.php, api/image.php,
 *        api/health.php, api/install.php, the CLI tests) starts with ONE
 *        line: require .../backend/bootstrap.php. That keeps the setup
 *        identical everywhere and means no page can forget a step.
 * COURSE: Java 2 (include / require_once to reuse code, like
 *        components/header.php), Java 10 (error handling switched on
 *        before anything else runs), Java 12 (bootstrap.php of hosting-demo:
 *        display_errors off, config loaded from a private folder).
 * CONNECTS TO: config.php, config.local.php (optional), lib/*.php,
 *        routes.php (loaded later by the router only).
 * =====================================================================
 */
declare(strict_types=1);

// Never print raw PHP errors into the JSON or HTML that browsers receive.
// They go to the private log instead (lib/errors.php). — Java 10 / 12
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

define('ECHOO_BACKEND', __DIR__);

/**
 * Returns the merged configuration array (config.php + config.local.php).
 * A static variable caches it so the files are read only once per request.
 */
function echoo_config(): array
{
    static $config = null;
    if ($config === null) {
        $config = require ECHOO_BACKEND . '/config.php';
        $local = ECHOO_BACKEND . '/config.local.php';
        if (is_file($local)) {
            $override = require $local;
            if (is_array($override)) {
                $config = array_replace_recursive($config, $override);
            }
        }
    }
    return $config;
}

// Order matters: errors first (so later failures are caught), then the
// small helpers, then the pieces that use them.
require_once ECHOO_BACKEND . '/lib/errors.php';     // Java 10
require_once ECHOO_BACKEND . '/lib/http.php';       // Java 12
require_once ECHOO_BACKEND . '/lib/helpers.php';    // Java 1 + 3
require_once ECHOO_BACKEND . '/lib/files.php';      // Java 2 + 4
require_once ECHOO_BACKEND . '/lib/db.php';         // Java 5
require_once ECHOO_BACKEND . '/lib/crypto.php';     // Java 7
require_once ECHOO_BACKEND . '/lib/auth.php';       // Java 7 + 8
require_once ECHOO_BACKEND . '/lib/validate.php';   // Java 9
require_once ECHOO_BACKEND . '/lib/menu.php';       // Java 11
require_once ECHOO_BACKEND . '/lib/repository.php'; // Java 3 + 5 + 6
require_once ECHOO_BACKEND . '/lib/actions.php';    // all weeks together

date_default_timezone_set((string)(echoo_config()['timezone'] ?? 'UTC'));

echoo_install_error_handlers();
