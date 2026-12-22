<?php

/**
 * Setup for Users module.
 *
 * Owns user-lifecycle state: is_activated (registration → activation),
 * moderation_status (future), and the inactive-account cleanup cron.
 *
 * Version: 0.7.6
 * Author: DevFrappe
 * Email: dev.frappe@proton.me
 * License: GPL v2 or later
 *
 * Include from functions.php (before Gateway):
 * require_once get_template_directory() . '/inc/users/setup.php';
 */

declare(strict_types=1);

namespace Users;

// Load helper function first so function_exists('users') becomes true immediately.
require_once __DIR__ . '/helpers.php';

// PSR-4 style autoloader for Users namespace
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, __NAMESPACE__ . '\\')) {
        return;
    }

    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen(__NAMESPACE__) + 1)) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

// Initialize Users singleton BEFORE Gateway (priority 5) so hook registration
// precedes any user_register / after_password_reset / login events Gateway triggers.
add_action('after_setup_theme', static function (): void {
    \users();
}, 3);
