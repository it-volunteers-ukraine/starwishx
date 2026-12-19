<?php

/**
 * Chat module — bootstrap
 *
 * The notification feed in the Launchpad and the unread badges. It reads
 * sw_notifications, which the Notifications module fills.
 *
 * Version: 0.7.5
 * Author: DevFrappe
 * Email: dev.frappe@proton.me
 * License: GPL v2 or later
 *
 * File: inc/chat/setup.php
 */

declare(strict_types=1);

namespace Chat;

require_once __DIR__ . '/helpers.php';

// PSR-4 for Chat\*: Chat\Panels\ChatPanel is Panels/ChatPanel.php
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, __NAMESPACE__ . '\\')) {
        return;
    }

    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen(__NAMESPACE__) + 1)) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

// After Notifications (12), before the Launchpad (20), which asks for panels.
add_action('after_setup_theme', static function (): void {
    \chat();
}, 18);
