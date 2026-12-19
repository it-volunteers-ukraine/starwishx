<?php

/**
 * Social Share module — bootstrap
 *
 * The Share popover on the single opportunity, news and project pages:
 * template-parts/social-share.php, with its Interactivity API store. No REST,
 * no DB, no hooks: the template part asks for what it needs.
 *
 * File: inc/social-share/setup.php
 */

declare(strict_types=1);

namespace SocialShare;

require_once __DIR__ . '/helpers.php';

// PSR-4 for SocialShare\*: SocialShare\Enums\Network is Enums/Network.php
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, __NAMESPACE__ . '\\')) {
        return;
    }

    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen(__NAMESPACE__) + 1)) . '.php';

    if (is_file($file)) {
        require $file;
    }
});
