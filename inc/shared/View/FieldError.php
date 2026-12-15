<?php

/**
 * A form field's inline error, tied to its control.
 *
 * The message is a sibling of the control, not part of its <label> - there it
 * would join the field's name. The control points at it (aria-describedby)
 * and says it is invalid (aria-invalid), so a screen reader reads "Title,
 * invalid entry, Title is required." on focus.
 *
 *   <input id="lp-title" <?= FieldError::attributes('lp-title', 'state.invalid.x.title') ?>>
 *   <?= FieldError::message('lp-title', 'state.panels.x.fieldErrors.title') ?>
 *
 * Two paths, because the store keeps messages and aria-invalid is a boolean:
 * the store's `invalid` getter turns one into the other (invalidFields() in
 * inc/shared/Assets/store-utils.ts).
 *
 * File: inc/shared/View/FieldError.php
 */

declare(strict_types=1);

namespace Shared\View;

final class FieldError
{
    /**
     * The control's attributes.
     *
     * @param string $id          The control's id; its error's is "{$id}-error".
     * @param string $invalidPath Store path to "has this field an error?".
     * @param string $describedBy Ids of other texts about the control, e.g. a hint.
     */
    public static function attributes(string $id, string $invalidPath, string $describedBy = ''): string
    {
        return sprintf(
            'aria-describedby="%s" data-wp-bind--aria-invalid="%s"',
            esc_attr(trim("{$describedBy} {$id}-error")),
            esc_attr($invalidPath)
        );
    }

    /**
     * The message, hidden while there is none.
     *
     * @param string $id          The control's id.
     * @param string $messagePath Store path to the message (null for none).
     */
    public static function message(string $id, string $messagePath): string
    {
        return sprintf(
            '<span id="%1$s-error" class="exclamation-circle__error" hidden'
                . ' data-wp-bind--hidden="!%2$s" data-wp-text="%2$s"></span>',
            esc_attr($id),
            esc_attr($messagePath)
        );
    }
}
