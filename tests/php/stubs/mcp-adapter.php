<?php

/**
 * The MCP Adapter plugin, as the theme uses it: signatures only, for editors
 * and PHPStan (phpstan.neon: scanFiles). Copied from version 0.7.4.
 *
 * Never load this file: the real class comes with the plugin.
 *
 * File: tests/php/stubs/mcp-adapter.php
 */

declare(strict_types=1);

namespace WP\MCP\Core;

final class McpAdapter
{
    /**
     * @param array<class-string> $mcp_transports
     * @param list<string>        $tools
     * @param list<string>        $resources
     * @param list<string>        $prompts
     * @return McpAdapter|\WP_Error
     */
    public function create_server(string $server_id, string $server_route_namespace, string $server_route, string $server_name, string $server_description, string $server_version, array $mcp_transports, ?string $error_handler, ?string $observability_handler = null, array $tools = [], array $resources = [], array $prompts = [], ?callable $transport_permission_callback = null)
    {
    }
}
