<?php

/**
 * Menu module — Core Singleton
 * The header navigation's editor field and the login popup's store. The menus
 * themselves are rendered by Menu\Walkers (header.php).
 *
 * Version: 0.7.5
 * Author: DevFrappe
 * Email: dev.frappe@proton.me
 * License: GPL v2 or later
 *
 * File: inc/menu/Core/MenuCore.php
 */

declare(strict_types=1);

namespace Menu\Core;

use Shared\Build\AssetFile;

final class MenuCore
{
    private static ?self $instance = null;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    private function __construct()
    {
        add_action('acf/init', [$this, 'registerAcfFields']);
        add_action('wp_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    /**
     * The login popup's store, on every page but for guests only: they are who
     * the menu's "auth gate" stops. The popup itself is in header.php.
     */
    public function enqueueAssets(): void
    {
        if (is_user_logged_in()) {
            return;
        }

        $asset = AssetFile::read('assets/js/menu-store.module.js', ['@wordpress/interactivity']);
        wp_register_script_module(
            '@starwishx/menu',
            $asset['url'],
            $asset['dependencies'],
            $asset['version']
        );
        wp_enqueue_script_module('@starwishx/menu');

        // inc/menu/Assets/stores.ts: MenuState
        wp_interactivity_state('menu', [
            'showAuthPopup' => false,
        ]);
    }

    /**
     * The menu item field the mobile menu reads (Menu\Walkers\MobileWalker).
     * The other two, the picture and the auth gate, are in
     * acf-json/group_68d1833a6ee41.json.
     */
    public function registerAcfFields(): void
    {
        if (!function_exists('acf_add_local_field_group')) {
            return;
        }

        acf_add_local_field_group([
            'key'    => 'group_menu_item_mobile',
            'title'  => 'Mobile menu',
            'fields' => [
                [
                    'key'           => 'field_mobile_submenu_type',
                    'label'         => 'Submenu type in the mobile version',
                    'name'          => 'mobile_submenu_type',
                    'type'          => 'select',
                    'choices'       => [
                        ''            => 'Regular item (submenu is not displayed)',
                        'custom_grid' => 'Custom grid (like Opportunities)',
                    ],
                    'default_value' => false,
                    'allow_null'    => true,
                    'ui'            => true,
                ],
            ],
            'location' => [
                [
                    [
                        'param'    => 'nav_menu_item',
                        'operator' => '==',
                        'value'    => 'all',
                    ],
                ],
            ],
        ]);
    }
}
