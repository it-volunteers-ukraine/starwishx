<?php

/**
 * Menu module — bootstrap (header navigation)
 *
 * Version: 0.7.6
 * Author: DevFrappe
 * Email: dev.frappe@proton.me
 * License: GPL v2 or later
 *
 * File: inc/menu/setup.php
 */

declare(strict_types=1);

namespace Menu;

require_once __DIR__ . '/helpers.php';

// PSR-4 for Menu\*: Menu\Walkers\DesktopWalker is Walkers/DesktopWalker.php
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, __NAMESPACE__ . '\\')) {
        return;
    }

    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen(__NAMESPACE__) + 1)) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

add_action('after_setup_theme', static function (): void {
    \menu();
});
