<?php

/**
 * intl-tel-input, the phone field widget, from jsDelivr at a pinned version.
 *
 * Used by the contact form (ContactCore) and the Launchpad profile
 * (LaunchpadCore). The stores' types for it are in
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

    /** Register (once) and enqueue the widget's CSS and its all-in-one JS (with utils). */
    public static function enqueue(): void
    {
        $base = 'https://cdn.jsdelivr.net/npm/intl-tel-input@' . self::VERSION . '/build';

        if (! wp_style_is(self::HANDLE, 'registered')) {
            wp_register_style(self::HANDLE, "{$base}/css/intlTelInput.min.css", [], self::VERSION);
        }
        wp_enqueue_style(self::HANDLE);

        if (! wp_script_is(self::HANDLE, 'registered')) {
            wp_register_script(
                self::HANDLE,
                "{$base}/js/intlTelInputWithUtils.min.js",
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
