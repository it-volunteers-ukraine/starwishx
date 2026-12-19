<?php

/**
 * Social Share module — Core Singleton
 * The Share popover's script module and its texts.
 *
 * File: inc/social-share/Core/SocialShareCore.php
 */

declare(strict_types=1);

namespace SocialShare\Core;

use Shared\Build\AssetFile;

final class SocialShareCore
{
    private static ?self $instance = null;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    private function __construct()
    {
    }

    /**
     * Called by template-parts/social-share.php, so the store is on the pages
     * that show the popover and no others. Not too late for it: classic themes
     * print script modules and their state in the footer. Safe to call twice.
     */
    public function enqueueAssets(): void
    {
        $asset = AssetFile::read('assets/js/social-share-store.module.js', ['@wordpress/interactivity']);
        wp_register_script_module(
            '@starwishx/social-share',
            $asset['url'],
            $asset['dependencies'],
            $asset['version']
        );
        wp_enqueue_script_module('@starwishx/social-share');

        // inc/social-share/Assets/stores.ts: SocialShareState
        wp_interactivity_state('social-share', [
            'i18n' => [
                'copiedLabel' => __('Link copied!', 'starwishx'),
                'copyFailed'  => __('Copy failed', 'starwishx'),
            ],
        ]);
    }
}
