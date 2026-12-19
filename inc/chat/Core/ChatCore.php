<?php

/**
 * Chat module — Core Singleton
 * The notification feed in the Launchpad (Chat\Panels\ChatPanel), its REST
 * routes and store, and the unread badges.
 *
 * Version: 0.7.5
 * Author: DevFrappe
 * Email: dev.frappe@proton.me
 * License: GPL v2 or later
 *
 * File: inc/chat/Core/ChatCore.php
 */

declare(strict_types=1);

namespace Chat\Core;

use Chat\Api\ActivityController;
use Chat\Panels\ChatPanel;
use Chat\Services\ActivityService;
use Launchpad\Core\PanelRegistry;
use Shared\Build\AssetFile;

final class ChatCore
{
    private static ?self $instance = null;

    private readonly ActivityService $activityService;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    private function __construct()
    {
        $this->activityService = new ActivityService(\notifications()->service());

        add_action('rest_api_init', [$this, 'registerRestRoutes']);
        add_action('launchpad_register_panels', [$this, 'registerPanels']);
        add_action('wp_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    public function registerRestRoutes(): void
    {
        new ActivityController($this->activityService)->registerRoutes();
    }

    public function registerPanels(PanelRegistry $registry): void
    {
        $registry->register('chat', new ChatPanel($this->activityService), 25);
    }

    /**
     * The store, for the feed and the badge on its tab: the Launchpad only.
     * The badge in the header of the other pages never changes after it is
     * printed, so it needs no script (template-parts/control-header-auth.php).
     */
    public function enqueueAssets(): void
    {
        if (!is_page('launchpad') || !is_user_logged_in()) {
            return;
        }

        $asset = AssetFile::read('assets/js/chat-store.module.js', ['@wordpress/interactivity']);
        wp_register_script_module(
            '@starwishx/chat',
            $asset['url'],
            $asset['dependencies'],
            $asset['version']
        );
        wp_enqueue_script_module('@starwishx/chat');

        // inc/chat/Assets/types.ts: ChatServerState
        wp_interactivity_state('chat', [
            'unreadCount' => $this->activityService->getUnreadCount(get_current_user_id()),
            'config'      => [
                'nonce'    => wp_create_nonce('wp_rest'),
                'restUrl'  => rest_url('chat/v1/'),
                'messages' => [
                    'loadError' => __('Failed to load activity.', 'starwishx'),
                    'markError' => __('Failed to mark as read.', 'starwishx'),
                    'justNow'   => __('just now', 'starwishx'),
                ],
            ],
        ]);
    }

    public function activityService(): ActivityService
    {
        return $this->activityService;
    }

    /**
     * The current user's unread count as the badges show it: "3", "99+", or ""
     * when all is read. The store does the same (chat/getters.ts: badgeText).
     */
    public function unreadBadge(): string
    {
        $count = $this->activityService->getUnreadCount(get_current_user_id());

        return match (true) {
            $count > 99 => '99+',
            $count > 0  => (string) $count,
            default     => '',
        };
    }
}
