<?php

/**
 * libphonenumber, as the theme uses it: signatures only, for editors and
 * PHPStan (phpstan.neon: scanFiles).
 *
 * The real library comes with the ACF Phone Number plugin, outside the theme,
 * so neither of them sees it. Copied from giggsey/libphonenumber-for-php
 * 9.0.27; add a method here when the theme starts calling it.
 *
 * Never load this file: the theme asks class_exists() whether the library is
 * there (Shared\Policy\PhonePolicy), and these classes do nothing.
 *
 * File: tests/php/stubs/libphonenumber.php
 */

declare(strict_types=1);

namespace libphonenumber;

class PhoneNumber {}

class NumberParseException extends \Exception {}

class PhoneNumberUtil
{
    public static function getInstance(): PhoneNumberUtil {}

    /**
     * @param string|null $defaultRegion Upper-case region of a number without a + prefix.
     * @throws NumberParseException When the string is not a viable phone number.
     */
    public function parse(string $numberToParse, ?string $defaultRegion = null, ?PhoneNumber $phoneNumber = null, bool $keepRawInput = false): PhoneNumber {}

    public function isValidNumber(PhoneNumber $number): bool {}

    /** The upper-case region the number is from, or null when none matches. */
    public function getRegionCodeForNumber(PhoneNumber $number): ?string {}
}
