<?php

/**
 * Setup for
 * Projects - Single Project Page
 * Version: 0.7.5
 * Author: DevFrappe
 * Email: dev.frappe@proton.me
 *
 * License: GPL v2 or later
 *
 * Include from functions.php:
 * require_once get_template_directory() . '/inc/projects/setup.php';
 */

declare(strict_types=1);

namespace Projects;

// Load helper functions first
require_once __DIR__ . '/helpers.php';

// PSR-4 for Projects\*: Projects\Core\ProjectsCore is Core/ProjectsCore.php
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, __NAMESPACE__ . '\\')) {
        return;
    }

    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen(__NAMESPACE__) + 1)) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

// Projects owns no page and registers no rewrites - /projects/ is the CPT
// archive, served by archive-project.php through the template hierarchy.

// Initialize Projects
add_action('after_setup_theme', static function (): void {
    \projects();
}, 20);
