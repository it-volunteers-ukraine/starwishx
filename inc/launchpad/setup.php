<?php

/**
 * Setup for
 * Launchpad user admin panel app
 * Version: 0.7.5
 * Author: DevFrappe
 * Email: dev.frappe@proton.me
 * 
 * License: GPL v2 or later
 *
 * Include from functions.php:
 * require_once get_template_directory() . '/inc/launchpad/setup.php';
 */

declare(strict_types=1);

namespace Launchpad;

use Launchpad\Cli\MigrateOpportunityDatesCommand;
use Launchpad\Data\Migrations\MigrationManager;

// Load helper functions first
require_once __DIR__ . '/helpers.php';

// PSR-4 for Launchpad\*: Launchpad\Api\MainController is Api/MainController.php
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, __NAMESPACE__ . '\\')) {
        return;
    }

    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen(__NAMESPACE__) + 1)) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

// Primary trigger: Theme Activation
// Runs ONCE when admin activates the theme
add_action('after_switch_theme', static function (): void {
    MigrationManager::maybeRunMigrations();
});

// The Launchpad page: created on activation, protected from deletion.
// ManagedPage handles both, plus the case where the theme is deployed over
// Git or FTP and after_switch_theme never fires.
\Shared\Core\ManagedPage::register([
    'option'   => 'launchpad_page_id',
    'slug'     => 'launchpad',
    'title'    => static fn(): string => __('Launchpad', 'starwishx'),
    'template' => 'templates/page-launchpad.php',
]);

// Self healing trigger: Admin Pages Only
// Catches deployments via FTP/Git where theme wasn't switched
add_action('admin_init', static function (): void {
    MigrationManager::maybeRunMigrations();
});

// Initialize Launchpad
add_action('after_setup_theme', static function (): void {
    \launchpad();
}, 20);

// Register WP-CLI commands only when CLI is loaded.
if (defined('WP_CLI') && WP_CLI) {
    MigrateOpportunityDatesCommand::register();
    update_option('starwish_run_opportunity_dates_migration', 1);
}
