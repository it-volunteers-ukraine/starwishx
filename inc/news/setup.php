<?php

/**
 * News module — bootstrap
 *
 * File: inc/news/setup.php
 */

declare(strict_types=1);

namespace News;

require_once __DIR__ . '/helpers.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'News\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
});

add_action('after_setup_theme', static function (): void {
    \sw_news();
    Mcp\NewsMcpServer::boot();
}, 15);
