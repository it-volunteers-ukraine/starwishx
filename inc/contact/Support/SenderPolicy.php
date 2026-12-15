<?php

/**
 * Who the contact form does not serve.
 *
 * Two separate rules, with different answers to the visitor:
 *   - Email: the project deals with no one from the sanctioned countries, and
 *     their addresses bring scam ("join our WhatsApp"). The controller drops
 *     these messages and still answers with the usual success.
 *   - Phone: countries the phone field does not offer. The visitor sees the
 *     usual "invalid phone number".
 *
 * File: inc/contact/Support/SenderPolicy.php
 */

declare(strict_types=1);

namespace Contact\Support;

use Shared\Policy\PhonePolicy;

final class SenderPolicy
{
    /** Top-level domains, lower case; the Cyrillic ones in their ASCII (punycode) form. */
    private const array BLOCKED_EMAIL_TLDS = [
        'ru',
        'su',
        'xn--p1ai',  // .рф
        'by',
        'xn--90ais', // .бел
        'ir',
    ];

    /**
     * ISO 3166-1 alpha-2, lower case: intlTelInput's excludeCountries.
     * Russia and Kazakhstan share +7, so with only one of them excluded the
     * widget reads every +7 number as the other's.
     */
    public const array EXCLUDED_PHONE_COUNTRIES = ['ru', 'kz'];

    /** Is the (valid, sanitised) address under a blocked top-level domain? */
    public static function isBlockedEmail(string $email): bool
    {
        $domain = (string) strrchr($email, '@');
        $tld    = substr((string) strrchr($domain, '.'), 1);

        return in_array(strtolower($tld), self::BLOCKED_EMAIL_TLDS, true);
    }

    /** Is the (valid) number from a country the form does not accept? */
    public static function isExcludedPhone(string $phone): bool
    {
        $country = PhonePolicy::countryOf($phone);

        return $country !== null && in_array($country, self::EXCLUDED_PHONE_COUNTRIES, true);
    }
}
