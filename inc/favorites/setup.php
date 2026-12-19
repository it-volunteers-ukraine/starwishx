<?php

/**
 * Setup for Favorites module
 *
 * Independent module for managing user favorites across the application.
 * Consumed by: Launchpad, Listing, Projects.
 *
 * Version: 0.7.6
 * Author: DevFrappe
 * Email: dev.frappe@proton.me
 * License: GPL v2 or later
 *
 * Include from functions.php:
 * require_once get_template_directory() . '/inc/favorites/setup.php';
 */

declare(strict_types=1);

namespace Favorites;

// Load helper functions first
require_once __DIR__ . '/helpers.php';

// PSR-4 for Favorites\*: Favorites\Api\FavoritesController is Api/FavoritesController.php
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, __NAMESPACE__ . '\\')) {
        return;
    }

    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen(__NAMESPACE__) + 1)) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

// Initialize Favorites (before Launchpad/Listing/Projects)
add_action('after_setup_theme', static function (): void {
    \favorites();
}, 15);
