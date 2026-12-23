<?php

/**
 * Proof of concept: an MCP server with one tool, "create a news draft", for
 * an AI client on the developer's own computer.
 *
 * It needs the MCP Adapter plugin and is reachable through WP-CLI only:
 *
 *   wp mcp-adapter serve --server=starwishx-news --user=<editor>
 *
 * The server has no web transport, so it adds no REST route, and it doesn't
 * exist outside WP-CLI on a local site. Whoever can run WP-CLI already has
 * the whole site, so --user is not a login. Remote access needs a real one
 * before this may leave the local site.
 *
 * File: inc/news/Mcp/NewsMcpServer.php
 */

declare(strict_types=1);

namespace News\Mcp;

use WP\MCP\Core\McpAdapter;

final class NewsMcpServer
{
    public const string ID = 'starwishx-news';

    public static function boot(): void
    {
        // On every request: the plugin's own server would open
        // /wp-json/mcp/mcp-adapter-default-server to every logged-in user.
        add_filter('mcp_adapter_create_default_server', '__return_false');

        if (!self::isAvailable()) {
            return;
        }

        $ability = new NewsDraftAbility();
        add_action('wp_abilities_api_categories_init', $ability->registerCategory(...));
        add_action('wp_abilities_api_init', $ability->register(...));
        add_action('mcp_adapter_init', self::register(...));
    }

    private static function isAvailable(): bool
    {
        return defined('WP_CLI') && WP_CLI && wp_get_environment_type() === 'local';
    }

    private static function register(McpAdapter $adapter): void
    {
        $result = $adapter->create_server(
            self::ID,
            'starwishx-mcp/v1', // Required, but unused without a web transport.
            'news',
            'StarwishX News',
            'Adds news drafts to the StarwishX site.',
            '0.1.0',
            [], // No web transport: WP-CLI only.
            null,
            null,
            [NewsDraftAbility::NAME],
        );

        if (is_wp_error($result)) {
            \WP_CLI::warning($result->get_error_message()); // stderr; stdout is the protocol's
        }
    }
}
