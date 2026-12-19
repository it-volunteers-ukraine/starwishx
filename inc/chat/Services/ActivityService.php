<?php

/**
 * A user's notifications as the feed shows them.
 *
 * File: inc/chat/Services/ActivityService.php
 */

declare(strict_types=1);

namespace Chat\Services;

use Notifications\Services\NotificationService;

final class ActivityService
{
    /** Notifications at a time: the first ones with the page, the next over REST. */
    public const int PER_PAGE = 15;

    /** @var array<int, int> Unread counts by user: several badges ask for the same one. */
    private array $unreadCounts = [];

    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * The user's notifications, newest first.
     *
     * @param int $before Only those older than the one with this id ("Load more").
     * @return array{items: list<array<string, int|string|bool>>, hasMore: bool}
     */
    public function getActivity(int $userId, int $before = PHP_INT_MAX, int $limit = self::PER_PAGE): array
    {
        // One more than asked for tells whether there are more, without counting them.
        $rows    = $this->notifications->getForRecipient($userId, $limit + 1, $before);
        $hasMore = count($rows) > $limit;
        $rows    = array_slice($rows, 0, $limit);

        // All the avatars' users at once, not a query for each.
        cache_users(array_unique(array_filter(array_map(intval(...), array_column($rows, 'actor_id')))));

        return [
            'items'   => array_map(self::formatItem(...), $rows),
            'hasMore' => $hasMore,
        ];
    }

    public function getUnreadCount(int $userId): int
    {
        return $this->unreadCounts[$userId] ??= $this->notifications->countUnreadForRecipient($userId);
    }

    public function markRead(int $notificationId, int $userId): bool
    {
        unset($this->unreadCounts[$userId]);

        return $this->notifications->markRead($notificationId, $userId);
    }

    public function markAllRead(int $userId): int
    {
        unset($this->unreadCounts[$userId]);

        return $this->notifications->markAllRead($userId);
    }

    /**
     * One notification: inc/chat/Assets/types.ts, ActivityItem. Its texts are
     * plain, as they were when it happened (NotificationService).
     *
     * @return array<string, int|string|bool>
     */
    private static function formatItem(object $row): array
    {
        $context = json_decode($row->context ?? '', true) ?: [];

        return [
            'id'             => (int) $row->id,
            'isRead'         => (bool) $row->is_read,
            'actorName'      => $context['actor_display_name'] ?? '',
            'actorAvatar'    => get_avatar_url((int) $row->actor_id, ['size' => 40]) ?: '',
            'action'         => self::action($row->type),
            'postTitle'      => $context['post_title'] ?? '',
            'postUrl'        => $context['post_url'] ?? '',
            'commentExcerpt' => $context['comment_excerpt'] ?? '',
            // Stored in the site's timezone; sent with a zone, as visitors can be in another.
            'createdAt'      => get_gmt_from_date($row->created_at, DATE_ATOM),
        ];
    }

    /** What happened, between the actor's name (if it is told) and the post's title. */
    private static function action(string $type): string
    {
        return match ($type) {
            'comment_reply'                 => __('replied to your review on', 'starwishx'),
            'opportunity_pending'           => __('submitted a new opportunity for review:', 'starwishx'),
            'opportunity_published'         => __('Your opportunity has been published:', 'starwishx'),
            'opportunity_returned_to_draft' => __('Your opportunity needs revisions:', 'starwishx'),
            default                         => __('left a review on', 'starwishx'),
        };
    }
}
