<?php

/**
 * Where the Share popover can send a page, in the order it shows them. A
 * case's name is the brand's name, as people read it.
 *
 * File: inc/social-share/Enums/Network.php
 */

declare(strict_types=1);

namespace SocialShare\Enums;

/** Backed by the icon's id in the sprite (src/img/sprites-svgs). */
enum Network: string
{
    case Facebook = 'icon-facebook';
    case LinkedIn = 'icon-linkedin';
    case WhatsApp = 'icon-whatsapp';
    case Viber    = 'icon-viber';
    case Telegram = 'icon-telegram';
    case X        = 'icon-twitterx';

    /**
     * The network's "share this" link for a page.
     *
     * @param string $title Plain text, not HTML.
     */
    public function shareUrl(string $url, string $title): string
    {
        // Facebook and LinkedIn read the title from the page itself;
        // WhatsApp and Viber only take a message.
        [$address, $query] = match ($this) {
            self::Facebook => ['https://www.facebook.com/sharer/sharer.php', ['u' => $url]],
            self::LinkedIn => ['https://www.linkedin.com/sharing/share-offsite/', ['url' => $url]],
            self::WhatsApp => ['https://wa.me/', ['text' => "{$title} {$url}"]],
            self::Viber    => ['viber://forward', ['text' => "{$title} {$url}"]],
            self::Telegram => ['https://t.me/share/url', ['url' => $url, 'text' => $title]],
            self::X        => ['https://x.com/intent/post', ['url' => $url, 'text' => $title]],
        };

        // RFC 3986: spaces as %20. Viber would show the default "+" as it is.
        return $address . '?' . http_build_query($query, arg_separator: '&', encoding_type: PHP_QUERY_RFC3986);
    }

    /** Viber's link starts the app; the others open a page. */
    public function opensPage(): bool
    {
        return $this !== self::Viber;
    }
}
