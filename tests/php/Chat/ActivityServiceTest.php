<?php

/**
 * The notification feed (Chat\Services\ActivityService): its order and parts,
 * what each notification says, and times that name their zone, so "5 min ago"
 * is right wherever the visitor is. And the unread badge.
 *
 * File: tests/php/Chat/ActivityServiceTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Chat;

use Chat\Services\ActivityService;
use Notifications\Data\Repositories\NotificationRepository;
use WP_UnitTestCase;

final class ActivityServiceTest extends WP_UnitTestCase
{
    private ActivityService $service;

    #[\Override]
    public function set_up(): void
    {
        parent::set_up();
        // Its own: the module's remembers unread counts for the whole request.
        $this->service = new ActivityService(\notifications()->service());
    }

    /** @param array<string, int|string|null> $data */
    private static function notify(int $userId, array $data = []): int
    {
        return (int) new NotificationRepository()->create($data + [
            'recipient_id' => $userId,
            'actor_id'     => 0,
            'type'         => 'new_comment',
            'object_id'    => 1,
            'context'      => '{}',
        ]);
    }

    /** @return list<int> */
    private function ids(array $feed): array
    {
        return array_column($feed['items'], 'id');
    }

    /** A notification stored at $createdAt (site time), as the feed sends it. */
    private function createdAt(string $createdAt): string
    {
        global $wpdb;

        $userId = self::factory()->user->create();
        $id     = self::notify($userId);
        $wpdb->update($wpdb->prefix . 'sw_notifications', ['created_at' => $createdAt], ['id' => $id]);

        return $this->service->getActivity($userId)['items'][0]['createdAt'];
    }

    public function test_times_are_sent_in_utc_winter_and_summer(): void
    {
        update_option('timezone_string', 'Europe/Kyiv');

        $this->assertSame('2026-12-19T11:00:53+00:00', $this->createdAt('2026-12-19 13:00:53'));
        $this->assertSame('2026-07-01T21:30:00+00:00', $this->createdAt('2026-07-02 00:30:00'));
    }

    public function test_a_new_notification_is_from_now(): void
    {
        update_option('timezone_string', 'Europe/Kyiv');

        $sent = strtotime($this->createdAt(current_time('mysql')));
        $this->assertEqualsWithDelta(time(), $sent, 5);
    }

    /** All in the same second, so only their ids put them in order. */
    public function test_the_feed_comes_in_parts_newest_first(): void
    {
        [$userId, $other] = self::factory()->user->create_many(2);
        $ids = array_map(static fn(): int => self::notify($userId), range(1, 5));
        self::notify($other);
        $newest = array_reverse($ids);

        $first = $this->service->getActivity($userId, limit: 2);
        $this->assertSame([$newest[0], $newest[1]], $this->ids($first));
        $this->assertTrue($first['hasMore']);

        // One that comes in meanwhile doesn't shift the next part.
        self::notify($userId);
        $second = $this->service->getActivity($userId, $newest[1], 2);
        $this->assertSame([$newest[2], $newest[3]], $this->ids($second));
        $this->assertTrue($second['hasMore']);

        $last = $this->service->getActivity($userId, $newest[3], 2);
        $this->assertSame([$newest[4]], $this->ids($last));
        $this->assertFalse($last['hasMore']);
    }

    public function test_there_is_no_more_when_the_part_is_exactly_full(): void
    {
        $userId = self::factory()->user->create();
        self::notify($userId);
        self::notify($userId);

        $this->assertFalse($this->service->getActivity($userId, limit: 2)['hasMore']);
        $this->assertSame(['items' => [], 'hasMore' => false], $this->service->getActivity(0));
    }

    /** @return array<string, array{string, string}> */
    public static function actions(): array
    {
        return [
            'review'    => ['new_comment', 'left a review on'],
            'reply'     => ['comment_reply', 'replied to your review on'],
            'submitted' => ['opportunity_pending', 'submitted a new opportunity for review:'],
            'published' => ['opportunity_published', 'Your opportunity has been published:'],
            'returned'  => ['opportunity_returned_to_draft', 'Your opportunity needs revisions:'],
        ];
    }

    /** @dataProvider actions */
    public function test_a_notification_says_what_happened(string $type, string $text): void
    {
        $userId = self::factory()->user->create();
        self::notify($userId, [
            'type'    => $type,
            'context' => (string) wp_json_encode(['post_title' => 'Гранти – 2027', 'post_url' => 'https://site.test/a/']),
        ]);
        $item = $this->service->getActivity($userId)['items'][0];

        $this->assertSame($text, $item['action']);
        $this->assertSame('Гранти – 2027', $item['postTitle']);
        $this->assertSame('https://site.test/a/', $item['postUrl']);
        $this->assertSame('', $item['actorName']);
        $this->assertFalse($item['isRead']);
    }

    /** The column allows NULL. */
    public function test_a_notification_without_context_is_shown(): void
    {
        $userId = self::factory()->user->create();
        self::notify($userId, ['context' => null]);

        $this->assertSame('', $this->service->getActivity($userId)['items'][0]['postTitle']);
    }

    public function test_the_avatars_do_not_cost_a_query_each(): void
    {
        global $wpdb;

        $userId = self::factory()->user->create();
        foreach (self::factory()->user->create_many(5) as $actorId) {
            self::notify($userId, ['actor_id' => $actorId]);
        }
        wp_cache_flush();
        wp_load_alloptions();

        $before = $wpdb->num_queries;
        $feed   = $this->service->getActivity($userId);

        // The notifications, the users, their meta.
        $this->assertCount(5, $feed['items']);
        $this->assertLessThanOrEqual(3, $wpdb->num_queries - $before);
    }

    public function test_the_unread_count_is_read_once_until_it_changes(): void
    {
        global $wpdb;

        $userId = self::factory()->user->create();
        $id     = self::notify($userId);
        self::notify($userId);
        self::notify($userId);

        $before = $wpdb->num_queries;
        $this->assertSame(3, $this->service->getUnreadCount($userId));
        $this->assertSame(3, $this->service->getUnreadCount($userId));
        $this->assertSame(1, $wpdb->num_queries - $before);

        $this->assertTrue($this->service->markRead($id, $userId));
        $this->assertSame(2, $this->service->getUnreadCount($userId));
        $this->assertSame(2, $this->service->markAllRead($userId));
        $this->assertSame(0, $this->service->getUnreadCount($userId));
    }

    /** @return array<string, array{int, string}> */
    public static function badges(): array
    {
        return ['none' => [0, ''], 'some' => [3, '3'], 'the most shown' => [99, '99'], 'more' => [100, '99+']];
    }

    /** @dataProvider badges */
    public function test_the_badge(int $unread, string $text): void
    {
        wp_set_current_user(self::factory()->user->create());
        for ($i = 0; $i < $unread; $i++) {
            self::notify(get_current_user_id());
        }

        $this->assertSame($text, \chat()->unreadBadge());
    }
}
