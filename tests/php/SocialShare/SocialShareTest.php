<?php

/**
 * The Share popover (template-parts/social-share.php): where each network's
 * link goes, what it says, and that it is only on pages visitors can open.
 *
 * File: tests/php/SocialShare/SocialShareTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\SocialShare;

use Dom\HTMLDocument;
use SocialShare\Enums\Network;
use Starwishx\Tests\Support\ChecksMarkup;
use WP_UnitTestCase;

final class SocialShareTest extends WP_UnitTestCase
{
    use ChecksMarkup;

    private const string URL = 'https://site.test/a/?b=1&c=2';

    private static function render(int $postId): HTMLDocument
    {
        ob_start();
        get_template_part('template-parts/social-share', null, ['post_id' => $postId]);

        return self::parse((string) ob_get_clean());
    }

    private static function isEnqueued(): bool
    {
        return in_array('@starwishx/social-share', wp_script_modules()->get_queue(), true);
    }

    #[\Override]
    public function set_up(): void
    {
        parent::set_up();
        wp_dequeue_script_module('@starwishx/social-share');
    }

    /** @return array<string, array{Network, string, array<string, string>}> */
    public static function links(): array
    {
        $title = 'Гранти – 50% & "більше"';
        $both  = "{$title} " . self::URL;

        return [
            'Facebook' => [Network::Facebook, 'https://www.facebook.com/sharer/sharer.php', ['u' => self::URL]],
            'LinkedIn' => [Network::LinkedIn, 'https://www.linkedin.com/sharing/share-offsite/', ['url' => self::URL]],
            'WhatsApp' => [Network::WhatsApp, 'https://wa.me/', ['text' => $both]],
            'Viber'    => [Network::Viber, 'viber://forward', ['text' => $both]],
            'Telegram' => [Network::Telegram, 'https://t.me/share/url', ['url' => self::URL, 'text' => $title]],
            'X'        => [Network::X, 'https://x.com/intent/post', ['url' => self::URL, 'text' => $title]],
        ];
    }

    /**
     * @dataProvider links
     * @param array<string, string> $expected
     */
    public function test_each_network_gets_the_page(Network $network, string $address, array $expected): void
    {
        $link = $network->shareUrl(self::URL, 'Гранти – 50% & "більше"');
        [$base, $query] = explode('?', $link, 2);
        parse_str($query, $sent);

        $this->assertSame($address, $base);
        $this->assertSame($expected, $sent);
        $this->assertStringNotContainsString('+', $query, 'a space is %20');
    }

    public function test_every_network_is_tested(): void
    {
        $this->assertSame(array_column(Network::cases(), 'name'), array_keys(self::links()));
    }

    /** WordPress returns "&#8211;" and "&amp;": a message must not show them. */
    public function test_the_title_is_shared_as_people_read_it(): void
    {
        $postId = self::factory()->post->create(['post_title' => 'Гранти - ветеранам & "родинам"']);
        $this->assertStringContainsString('&#', get_the_title($postId));

        $link = self::render($postId)->querySelector('a[href^="https://t.me/"]');
        parse_str((string) parse_url((string) $link?->getAttribute('href'), PHP_URL_QUERY), $sent);

        $this->assertSame(get_permalink($postId), $sent['url']);
        $this->assertSame('Гранти – ветеранам & “родинам”', $sent['text']);
    }

    public function test_markup(): void
    {
        $document = self::render(self::factory()->post->create());

        $this->assertControlsAreNamed($document);
        $this->assertIdsMatch($document);
        $this->assertCount(1 + count(Network::cases()), $document->querySelectorAll('menu > li > :is(a, button)[aria-label]'));
        // The styles and the live region both need it empty until a copy.
        $this->assertSame('', $document->querySelector('output')?->innerHTML);
        $this->assertSame(0, $document->querySelectorAll('[aria-haspopup]')->length);
    }

    /** viber:// starts an app: a new tab would stay empty. */
    public function test_only_pages_open_in_a_new_tab(): void
    {
        $document = self::render(self::factory()->post->create());

        $sameTab = [];
        foreach ($document->querySelectorAll('a:not([target])') as $link) {
            $sameTab[] = strtok((string) $link->getAttribute('href'), '?');
        }
        $this->assertSame(['viber://forward'], $sameTab);
        $this->assertCount(5, $document->querySelectorAll('a[target="_blank"][rel~="noopener"]'));
    }

    public function test_the_store_is_loaded_with_the_popover(): void
    {
        $this->assertFalse(self::isEnqueued());
        self::render(self::factory()->post->create());

        $this->assertTrue(self::isEnqueued());
        $this->assertSame(['copiedLabel', 'copyFailed'], array_keys(wp_interactivity_state('social-share')['i18n']));
    }

    /** Its link would be a 404 for whoever gets it. */
    public function test_a_draft_has_no_popover_and_no_store(): void
    {
        $document = self::render(self::factory()->post->create(['post_status' => 'draft']));

        $this->assertNull($document->querySelector('.social-share'));
        $this->assertFalse(self::isEnqueued());
    }
}
