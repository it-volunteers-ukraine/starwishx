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
            self::face($visiblePath, 'icon-eye-opened', __('Show password', 'starwishx')),
            self::face("!{$visiblePath}", 'icon-eye-closed', __('Hide password', 'starwishx'))
        );
    }

    /** One look of the button: an icon and its name, hidden by `$hiddenPath`. */
    private static function face(string $hiddenPath, string $icon, string $name): string
    {
        return sprintf(
            '<span data-wp-bind--hidden="%s">%s<span class="screen-reader-text">%s</span></span>',
            esc_attr($hiddenPath),
            sw_svg($icon, 23, class: 'btn-hide-pw__icon'),
            esc_html($name)
        );
    }
}
