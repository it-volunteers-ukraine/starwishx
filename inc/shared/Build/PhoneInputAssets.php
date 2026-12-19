<?php

/**
 * intl-tel-input, the phone field widget, from jsDelivr at a pinned version.
 *
 * The Launchpad profile (LaunchpadCore) enqueues it. The contact form
 * (ContactCore) hands urls() to its store, which loads them once the visitor
 * is near the form. The stores' types for it, and that loader, are in
 * inc/shared/Assets/phone-widget.ts: check them when changing VERSION.
 *
 * Pinned, not @latest: 27.0 moved the build/ files (they 404 from 27 on),
 * and an unpinned URL lets any release reach production unannounced.
 *
 * File: inc/shared/Build/PhoneInputAssets.php
 */

declare(strict_types=1);

namespace Shared\Build;

final class PhoneInputAssets
{
    public const string VERSION = '26.9.2';

    private const string HANDLE = 'intl-tel-input';

    /**
     * The widget's all-in-one script (with utils) and its stylesheet.
     *
     * @return array{script: string, style: string}
     */
    public static function urls(): array
    {
        $base = 'https://cdn.jsdelivr.net/npm/intl-tel-input@' . self::VERSION . '/build';

        return [
            'script' => "{$base}/js/intlTelInputWithUtils.min.js",
            'style'  => "{$base}/css/intlTelInput.min.css",
        ];
    }

    /** Register (once) and enqueue both. */
    public static function enqueue(): void
    {
        $urls = self::urls();

        if (! wp_style_is(self::HANDLE, 'registered')) {
            wp_register_style(self::HANDLE, $urls['style'], [], self::VERSION);
        }
        wp_enqueue_style(self::HANDLE);

        if (! wp_script_is(self::HANDLE, 'registered')) {
            wp_register_script(
                self::HANDLE,
                $urls['script'],
                [],
                self::VERSION,
                [
                    'in_footer' => true,
                    'strategy'  => 'defer',
                ]
            );
        }
        wp_enqueue_script(self::HANDLE);
    }
}
