<?php

/**
 * Shared Infrastructure Setup
 *
 * Common classes and utilities used by multiple modules.
 */

// Autoloader for Shared namespace
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'Shared\\')) {
        return;
    }

    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen('Shared\\'))) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

// Normalise WP core's rest_invalid_param errors into our field_errors
// contract so arg-level validate_callbacks reach the inline UI surface
// instead of the generic "Invalid parameter(s): X" banner. Hooked at the
// earliest REST init point so every subsequently-registered route inherits
// the rewrite.
add_action('rest_api_init', [\Shared\Core\AbstractApiController::class, 'bootErrorShapeFilter'], 0);

// Block enumeration of users/media/site-topology via default WP REST routes,
// the ?author=N redirect, and the wp-sitemap-users feed. Everyone below
// editorial staff is gated — guests and Launchpad users (subscribers,
// contributors); editors and admins keep the routes the block editor needs.
// Rules live in Shared\Policy\RestApiAccessPolicy and BackOfficePolicy.
\Shared\Http\RestApiGate::boot();
\Shared\Http\UserEnumerationGate::boot();
