<?php
// File: inc/shared/Policy/MessengerPolicy.php
declare(strict_types=1);

namespace Shared\Policy;

use WP_Error;

/**
 * Shared character-set policy for messenger handles (Telegram-style).
 *
 * Rules (mirror Telegram's public username policy — the canonical format):
 *   - 5 to 32 characters (handle length, excluding an optional leading "@")
 *   - Must start with a latin letter
 *   - Only latin letters, digits, and underscores
 *
 * The optional "@" prefix is accepted for UX (users often type it) but
 * is not counted toward the length. Callers decide whether the field is
 * required; this only validates format when a value is present.
 */
final class MessengerPolicy
{
    public const int MIN_LENGTH = 5;
    public const int MAX_LENGTH = 32;

    /**
     * Optional "@" + handle: a letter, then MIN-1..MAX-1 letters/digits/underscores.
     * Built from the length constants, and the bare source is what the
     * client's RegExp gets (getClientRules()), so PHP and JS test one pattern.
     */
    public const string PATTERN_SOURCE = '^@?[a-zA-Z][a-zA-Z0-9_]{'
        . (self::MIN_LENGTH - 1) . ',' . (self::MAX_LENGTH - 1) . '}$';
    public const string PATTERN = '/' . self::PATTERN_SOURCE . '/';

    public static function getMinLength(): int
    {
        return self::MIN_LENGTH;
    }

    public static function getMaxLength(): int
    {
        return self::MAX_LENGTH;
    }

    /**
     * Validate a messenger handle. Returns true on success, or a WP_Error
     * with code `invalid_messenger_format` on failure.
     *
     * Not called on empty input — callers decide whether the field is required.
     */
    #[\NoDiscard('a handle is only checked when the result is acted on')]
    public static function validate(string $value): true|WP_Error
    {
        if (!preg_match(self::PATTERN, $value)) {
            return new WP_Error('invalid_messenger_format', self::messageInvalid());
        }

        return true;
    }

    /**
     * Rules + i18n strings for client-side JS pre-validation.
     * Hydrated into Interactivity state via wp_interactivity_state().
     */
    public static function getClientRules(): array
    {
        return [
            'pattern'   => self::PATTERN_SOURCE, // no delimiters: JS RegExp takes the bare source
            'minLength' => self::MIN_LENGTH,
            'maxLength' => self::MAX_LENGTH,
            'messages'  => [
                'invalid' => self::messageInvalid(),
            ],
        ];
    }

    private static function messageInvalid(): string
    {
        return sprintf(
            /* translators: %1$d = minimum length, %2$d = maximum length. */
            __('Must be %1$d–%2$d characters, start with a letter, and use only latin letters, digits, and underscores.', 'starwishx'),
            self::MIN_LENGTH,
            self::MAX_LENGTH
        );
    }
}
