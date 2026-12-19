<?php

/**
 * The feed's panel and the unread badge in the header, and which pages load
 * the store: the Launchpad only, as no other page has anything for it to do.
 *
 * File: tests/php/Chat/ChatMarkupTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Chat;

use Dom\HTMLDocument;
use Notifications\Data\Repositories\NotificationRepository;
use Starwishx\Tests\Support\ChecksMarkup;
use WP_UnitTestCase;

final class ChatMarkupTest extends WP_UnitTestCase
{
    use ChecksMarkup;

    #[\Override]
    public function set_up(): void
    {
        parent::set_up();
        wp_dequeue_script_module('@starwishx/chat');
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
    }

    private static function panel(): HTMLDocument
    {
        $panel = \launchpad()->registry()->get('chat');
        self::assertNotNull($panel);
        return self::parse($panel->render());
    }

    private static function header(): HTMLDocument
    {
        ob_start();
        get_template_part('template-parts/control-header-auth');
        return self::parse((string) ob_get_clean());
    }

    private static function notify(): void
    {
        new NotificationRepository()->create([
            'recipient_id' => get_current_user_id(),
            'actor_id'     => 0,
            'type'         => 'comment_reply',
            'object_id'    => 1,
            'context'      => '{}',
        ]);
    }

    public function test_the_panel(): void
    {
        $document = self::panel();

        $this->assertControlsAreNamed($document);
        $this->assertIdsMatch($document);
        $this->assertListsAreKeyed($document);

        $this->assertNotNull($document->querySelector('ul[role="list"] li time[data-wp-bind--datetime]'));
        $this->assertStringContainsString(
            'Mark as read',
            (string) $document->querySelector('li button')?->textContent
        );
        foreach ($document->querySelectorAll('button') as $button) {
            $this->assertSame('button', $button->getAttribute('type'));
            $this->assertFalse($button->hasAttribute('data-wp-bind--disabled'), 'a disabled button loses focus');
        }
    }

    /** Nothing that depends on the feed shows before the store knows it. */
    public function test_the_panel_starts_with_nothing_wrong_shown(): void
    {
        $document = self::panel();

        foreach (['.chat-empty', '.chat-activity-list', '.chat-pagination', '.launchpad-loading'] as $part) {
            $this->assertTrue($document->querySelector($part)?->hasAttribute('hidden'), $part);
        }
    }

    public function test_the_header_badge_is_plain_html(): void
    {
        $this->assertNull(self::header()->querySelector('.launchpad-tab__badge'), 'nothing unread');

        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        self::notify();
        self::notify();
        $badge = self::header()->querySelector('.launchpad-tab__badge');

        $this->assertNotNull($badge);
        $this->assertSame('Unread notifications: 2', trim((string) preg_replace('/\s+/', ' ', $badge->textContent)));
        $this->assertSame([], array_filter(
            $badge->getAttributeNames(),
            static fn(string $name): bool => str_starts_with($name, 'data-wp-')
        ));
    }

    public function test_only_the_launchpad_loads_the_store(): void
    {
        $isEnqueued = static fn(): bool => in_array('@starwishx/chat', wp_script_modules()->get_queue(), true);
        $open = static function (string $name): void {
            $id = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => $name]);
            self::assertIsInt($id);
            $GLOBALS['wp_query']->query(['page_id' => $id]);
            \chat()->enqueueAssets();
        };

        $open('about');
        $this->assertFalse($isEnqueued(), 'another page');
        $open('launchpad');
        $this->assertTrue($isEnqueued(), 'the Launchpad');

        wp_dequeue_script_module('@starwishx/chat');
        wp_set_current_user(0);
        \chat()->enqueueAssets();
        $this->assertFalse($isEnqueued(), 'a guest');
    }
}
