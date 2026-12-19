<?php

/**
 * chat/v1: the user's notifications (GET), and marking one or all of them as
 * read (POST). Logged-in users with the wp_rest nonce only.
 *
 * GET pages by `before`, the id of the oldest notification the feed shows, not
 * by page number: ones that come in meanwhile don't push the pages down.
 *
 * File: inc/chat/Api/ActivityController.php
 */

declare(strict_types=1);

namespace Chat\Api;

use Chat\Services\ActivityService;
use Shared\Core\AbstractApiController;
use Shared\Validation\RestArg;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class ActivityController extends AbstractApiController
{
    #[\Override]
    protected $namespace = 'chat/v1';

    private const int PER_PAGE_MAX = 50;

    // Marking one and marking all share a bucket, so alternating them doesn't
    // double the budget; 200 an hour covers clicking through a long feed.
    private const int MARK_RATE_LIMIT_MAX    = 200;
    private const int MARK_RATE_LIMIT_WINDOW = HOUR_IN_SECONDS;

    // Reading the feed has its own, so Refresh doesn't use up the one above.
    private const int FETCH_RATE_LIMIT_MAX    = 120;
    private const int FETCH_RATE_LIMIT_WINDOW = HOUR_IN_SECONDS;

    public function __construct(private readonly ActivityService $service) {}

    #[\Override]
    public function registerRoutes(): void
    {
        $idArg = [
            'type'              => 'integer',
            'validate_callback' => RestArg::intRange(1, PHP_INT_MAX, __('Notification ID', 'starwishx')),
        ];

        register_rest_route($this->namespace, '/activity', [
            'methods'             => 'GET',
            'callback'            => [$this, 'getActivity'],
            'permission_callback' => [$this, 'checkLoggedInWithNonce'],
            'args'                => [
                'before'   => $idArg + ['default' => PHP_INT_MAX],
                'per_page' => [
                    'type'              => 'integer',
                    'default'           => ActivityService::PER_PAGE,
                    'validate_callback' => RestArg::intRange(1, self::PER_PAGE_MAX, __('Per page', 'starwishx')),
                ],
            ],
        ]);

        register_rest_route($this->namespace, '/activity/(?P<id>\d+)/read', [
            'methods'             => 'POST',
            'callback'            => [$this, 'markRead'],
            'permission_callback' => [$this, 'checkLoggedInWithNonce'],
            'args'                => ['id' => $idArg],
        ]);

        register_rest_route($this->namespace, '/activity/read-all', [
            'methods'             => 'POST',
            'callback'            => [$this, 'markAllRead'],
            'permission_callback' => [$this, 'checkLoggedInWithNonce'],
        ]);
    }

    public function getActivity(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $userId = get_current_user_id();

        $rateLimited = $this->rateLimit(
            'chat_fetch',
            $userId,
            self::FETCH_RATE_LIMIT_MAX,
            self::FETCH_RATE_LIMIT_WINDOW,
            __('Activity feed', 'starwishx')
        );
        if ($rateLimited !== null) {
            return $rateLimited;
        }

        return $this->success([
            ...$this->service->getActivity(
                $userId,
                (int) $request->get_param('before'),
                (int) $request->get_param('per_page')
            ),
            'unreadCount' => $this->service->getUnreadCount($userId),
        ]);
    }

    public function markRead(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $userId = get_current_user_id();

        $rateLimited = $this->markRateLimit($userId);
        if ($rateLimited !== null) {
            return $rateLimited;
        }

        // One answer for "doesn't exist", "not yours" and "already read":
        // telling them apart would say which ids exist.
        if (!$this->service->markRead((int) $request->get_param('id'), $userId)) {
            return $this->error(__('Notification not found.', 'starwishx'), 404, 'not_found');
        }

        return $this->success(['unreadCount' => $this->service->getUnreadCount($userId)]);
    }

    public function markAllRead(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $userId = get_current_user_id();

        $rateLimited = $this->markRateLimit($userId);
        if ($rateLimited !== null) {
            return $rateLimited;
        }

        return $this->success([
            'marked'      => $this->service->markAllRead($userId),
            'unreadCount' => 0,
        ]);
    }

    #[\NoDiscard]
    private function markRateLimit(int $userId): ?WP_Error
    {
        return $this->rateLimit(
            'chat_mark',
            $userId,
            self::MARK_RATE_LIMIT_MAX,
            self::MARK_RATE_LIMIT_WINDOW,
            __('Notification changes', 'starwishx')
        );
    }
}
