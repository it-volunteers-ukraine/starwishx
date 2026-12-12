<?php

/**
 * Contact module — the site's public contact links
 *
 * File: inc/contact/Support/ContactLinks.php
 */

declare(strict_types=1);

namespace Contact\Support;

use Uri\WhatWg\Url;

/**
 * The email / Telegram / LinkedIn / Facebook links from Theme Settings →
 * Common Info, normalised once for every surface that lists them: the
 * footer, the contact section (template-parts/contact-section.php) and the
 * starwishx/contact-card block.
 *
 * Editors type these fields loosely ("@handle", "t.me/handle" or
 * "https://t.me/handle"; a profile slug or a full URL), so the cleanup lives
 * here instead of being copied into each template. URLs are read with
 * PHP 8.5's WHATWG URL parser - the one browsers use - so a host in capitals
 * or http:// still counts. Channels that aren't configured are left out.
 * Not to be confused with Contact\Channels, which deliver form messages.
 *
 * Per entry: `label` is the translated row label ("Email:"), `text` the
 * address or handle as people should see it, `title` the network name from
 * the *_title field ("Telegram"; '' when empty). Which of them a surface
 * shows is that surface's choice.
 *
 * @phpstan-type ContactLink array{key: string, label: string, url: string, text: string, title: string, icon: string, external: bool}
 */
final class ContactLinks
{
    /** The channels read, each from its {key}_link / _name / _title options. */
    private const array KEYS = ['email', 'telegram', 'linkedin', 'facebook'];

    /** Hosts a Telegram link may use. */
    private const array TELEGRAM_HOSTS = ['t.me', 'telegram.me'];

    /** @var list<ContactLink>|null */
    private static ?array $links = null;

    /**
     * @return list<ContactLink>
     */
    public static function all(): array
    {
        return self::$links ??= self::build();
    }

    /**
     * @return list<ContactLink>
     */
    private static function build(): array
    {
        // ACF keeps option-page values out of autoload and reads two rows per
        // field (the value and its `_` field-key reference), one query each.
        // Prime them all in a single query; get_field() then hits the cache.
        $names = [];
        foreach (self::KEYS as $key) {
            foreach (['link', 'name', 'title'] as $part) {
                $names[] = "options_{$key}_{$part}";
                $names[] = "_options_{$key}_{$part}";
            }
        }
        wp_prime_option_caches($names);

        $links = [];

        $email = sanitize_email(self::option('email_link'));
        if ($email !== '') {
            $links[] = [
                'key'      => 'email',
                'label'    => __('Email:', 'starwishx'),
                'url'      => 'mailto:' . $email,
                'text'     => self::option('email_name') ?: $email,
                'title'    => self::option('email_title'),
                'icon'     => 'icon-email',
                'external' => false,
            ];
        }

        $handle = self::telegramHandle(self::option('telegram_link'));
        if ($handle !== '') {
            $links[] = [
                'key'      => 'telegram',
                'label'    => __('Telegram:', 'starwishx'),
                'url'      => 'https://t.me/' . rawurlencode($handle),
                'text'     => '@' . (self::option('telegram_name') ?: $handle),
                'title'    => self::option('telegram_title'),
                'icon'     => 'icon-telegram',
                'external' => true,
            ];
        }

        $linkedin = self::option('linkedin_link');
        if ($linkedin !== '') {
            $links[] = [
                'key'      => 'linkedin',
                'label'    => __('LinkedIn:', 'starwishx'),
                'url'      => self::profileUrl($linkedin, 'https://linkedin.com/in/'),
                'text'     => self::option('linkedin_name') ?: $linkedin,
                'title'    => self::option('linkedin_title'),
                'icon'     => 'icon-linkedin',
                'external' => true,
            ];
        }

        $facebook = self::option('facebook_link');
        if ($facebook !== '') {
            $links[] = [
                'key'      => 'facebook',
                'label'    => __('Facebook:', 'starwishx'),
                'url'      => self::profileUrl($facebook, 'https://facebook.com/'),
                'text'     => self::option('facebook_name') ?: $facebook,
                'title'    => self::option('facebook_title'),
                'icon'     => 'icon-facebook',
                'external' => true,
            ];
        }

        return $links;
    }

    /**
     * The handle in "@handle", "handle", "t.me/handle" or a t.me /
     * telegram.me URL; '' when there is none (a URL of another site).
     */
    private static function telegramHandle(string $value): string
    {
        $url = Url::parse($value);
        if ($url !== null) {
            return self::isTelegram($url) ? self::firstSegment($url) : '';
        }

        // No scheme: "t.me/handle", or a bare handle.
        $url = Url::parse('https://' . $value);
        if ($url !== null && self::isTelegram($url)) {
            return self::firstSegment($url);
        }

        return ltrim($value, '@');
    }

    private static function isTelegram(Url $url): bool
    {
        return in_array($url->getAsciiHost(), self::TELEGRAM_HOSTS, true);
    }

    /** "/handle/more" → "handle". */
    private static function firstSegment(Url $url): string
    {
        return strstr(ltrim($url->getPath(), '/') . '/', '/', true);
    }

    /**
     * An http(s) URL as given (normalised), else `$value` taken as the
     * profile path under `$base` ("slug", or "groups/slug": each segment
     * encoded).
     */
    private static function profileUrl(string $value, string $base): string
    {
        $url = Url::parse($value);
        if ($url !== null && in_array($url->getScheme(), ['http', 'https'], true)) {
            return $url->toAsciiString();
        }

        return $base . implode('/', array_map(rawurlencode(...), explode('/', trim($value, '/'))));
    }

    private static function option(string $name): string
    {
        $value = sw_get_field($name, 'option');

        return is_string($value) ? trim($value) : '';
    }
}
