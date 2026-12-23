<?php

/**
 * The button that shows or hides a password field's text.
 *
 * Its name is the text of the icon on show ("Show password" / "Hide
 * password"), so it always says what a press does.
 *
 * File: inc/shared/View/PasswordToggle.php
 */

declare(strict_types=1);

namespace Shared\View;

final class PasswordToggle
{
    /**
     * @param string $action      Store path to the action that flips the flag.
     * @param string $visiblePath Store path to the flag: is the text shown?
     */
    public static function render(string $action, string $visiblePath): string
    {
        return sprintf(
            '<button type="button" class="btn-hide-pw" data-wp-on--click="%s">%s%s</button>',
            esc_attr($action),
            self::face($visiblePath, 'icon-eye-opened', __('Show password', 'starwishx'), false),
            self::face("!{$visiblePath}", 'icon-eye-closed', __('Hide password', 'starwishx'), true)
        );
    }

    /**
     * One look of the button: an icon and its name, hidden by `$hiddenPath`.
     *
     * `$hiddenAtFirst` writes the starting state into the HTML: the gateway and
     * Launchpad templates are not run through wp_interactivity_process_directives(),
     * so until the store hydrates only the plain attribute applies. Without it
     * both icons overlap and the button is named "Show password Hide password".
     * A password field starts masked, so the "Hide" face starts hidden.
     */
    private static function face(string $hiddenPath, string $icon, string $name, bool $hiddenAtFirst): string
    {
        return sprintf(
            '<span%s data-wp-bind--hidden="%s">%s<span class="screen-reader-text">%s</span></span>',
            $hiddenAtFirst ? ' hidden' : '',
            esc_attr($hiddenPath),
            sw_svg($icon, 23, class: 'btn-hide-pw__icon'),
            esc_html($name)
        );
    }
}
