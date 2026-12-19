<?php

/**
 * Who is notified and how often, whatever the site's timezone, and that what
 * is stored is plain text: the feed, the emails and Telegram show it as it is.
 *
 * File: tests/php/Notifications/NotificationServiceTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Notifications;

use Notifications\Broadcast\EditorBroadcaster;
use Notifications\Data\Repositories\NotificationRepository;
use Notifications\Services\NotificationService;
use WP_UnitTestCase;

final class NotificationServiceTest extends WP_UnitTestCase
{
    private NotificationRepository $repository;
    private NotificationService $service;

    #[\Override]
    public function set_up(): void
    {
        parent::set_up();
        register_post_type('opportunity', ['public' => true]);

        $this->repository = new NotificationRepository();
        // No broadcast channels: nothing goes to Telegram.
        $this->service = new NotificationService($this->repository, new EditorBroadcaster([]));
    }

    /** @return array<string, array{string}> */
    public static function zones(): array
    {
        return ['behind UTC' => ['America/New_York'], 'UTC' => ['UTC'], 'ahead of UTC' => ['Europe/Kyiv']];
    }

    /** Moves the recipient's notifications $seconds into the past. */
    private static function age(int $userId, int $seconds): void
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}sw_notifications SET created_at = DATE_SUB(created_at, INTERVAL %d SECOND) WHERE recipient_id = %d",
            $seconds,
            $userId
        ));
    }

    private function countFor(int $userId): int
    {
        return count($this->repository->fetchForRecipient($userId, 50));
    }

    private static function opportunity(int $authorId, string $title = 'Гранти'): int
    {
        return self::factory()->post->create([
            'post_type'   => 'opportunity',
            'post_status' => 'pending',
            'post_author' => $authorId,
            'post_title'  => $title,
        ]);
    }

    /** @dataProvider zones */
    public function test_editors_hear_about_every_submission_once(string $zone): void
    {
        update_option('timezone_string', $zone);
        $editor = self::factory()->user->create(['role' => 'editor']);
        $author = self::factory()->user->create(['role' => 'contributor']);
        $postId = self::opportunity($author);

        $first = ['user_id' => $author, 'submitted_at' => time()];
        $this->service->handleOpportunityPending($postId, $first);
        $this->service->handleOpportunityPending($postId, $first);
        $this->assertSame(1, $this->countFor($editor), 'the same submission twice');

        self::age($editor, HOUR_IN_SECONDS);
        $this->service->handleOpportunityPending($postId, ['user_id' => $author, 'submitted_at' => time()]);
        $this->assertSame(2, $this->countFor($editor), 'submitted again an hour later');
    }

    /** @dataProvider zones */
    public function test_the_author_is_told_once_an_hour_at_most(string $zone): void
    {
        update_option('timezone_string', $zone);
        $author  = self::factory()->user->create(['role' => 'contributor']);
        $postId  = self::opportunity($author);
        $context = ['actor_id' => self::factory()->user->create(['role' => 'editor']), 'author_id' => $author];

        $this->service->handleOpportunityPublished($postId, $context);
        self::age($author, 50 * MINUTE_IN_SECONDS);
        $this->service->handleOpportunityPublished($postId, $context);
        $this->assertSame(1, $this->countFor($author), 'within the hour');

        self::age($author, 20 * MINUTE_IN_SECONDS);
        $this->service->handleOpportunityPublished($postId, $context);
        $this->assertSame(2, $this->countFor($author), 'after it');
    }

    /** @dataProvider zones */
    public function test_old_notifications_are_removed_after_30_days(string $zone): void
    {
        update_option('timezone_string', $zone);
        $author  = self::factory()->user->create(['role' => 'contributor']);
        $context = ['actor_id' => self::factory()->user->create(['role' => 'editor']), 'author_id' => $author];
        $this->service->handleOpportunityPublished(self::opportunity($author), $context);

        self::age($author, 30 * DAY_IN_SECONDS - 10 * MINUTE_IN_SECONDS);
        $this->repository->purgeOld(30);
        $this->assertSame(1, $this->countFor($author));

        self::age($author, 20 * MINUTE_IN_SECONDS);
        $this->repository->purgeOld(30);
        $this->assertSame(0, $this->countFor($author));
    }

    public function test_texts_are_stored_plain(): void
    {
        $author    = self::factory()->user->create(['role' => 'contributor']);
        $actor     = self::factory()->user->create(['display_name' => 'Олена &amp; Ко']);
        $postId    = self::opportunity($author, 'Гранти - "2027" & більше');
        $commentId = self::factory()->comment->create([
            'comment_post_ID' => $postId,
            'comment_content' => '5 &lt; 7 &amp; так',
        ]);
        $this->assertStringContainsString('&#8211;', get_the_title($postId), 'WordPress returns it ready for HTML');

        $this->service->handleCommentPosted($commentId, ['user_id' => $actor, 'post_id' => $postId, 'rating' => 5]);
        [$row]   = $this->repository->fetchForRecipient($author, 1);
        $context = json_decode($row->context, true);

        $this->assertStringContainsString('Гранти – ', $context['post_title']);
        $this->assertStringContainsString(' & більше', $context['post_title']);
        $this->assertStringNotContainsString('&#', $context['post_title']);
        $this->assertSame('5 < 7 & так', $context['comment_excerpt']);
        $this->assertSame('Олена & Ко', $context['actor_display_name']);
    }
}
