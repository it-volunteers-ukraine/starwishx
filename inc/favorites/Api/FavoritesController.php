<?php

/**
 * favorites/v1: the user's favorites (GET), and adding, removing and
 * toggling one. Logged-in users with the wp_rest nonce only.
 *
 * GET pages by offset, not page number: the Launchpad panel asks for what
 * comes after the cards it still shows, so the ones removed meanwhile
 * don't make it skip favorites (inc/launchpad/Assets/favorites/actions.ts).
 *
 * File: inc/favorites/Api/FavoritesController.php
 */

declare(strict_types=1);

namespace Favorites\Api;

use Closure;
use Favorites\Services\FavoritesService;
use Shared\Core\AbstractApiController;
use Shared\Validation\RestArg;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

final class FavoritesController extends AbstractApiController
{
    #[\Override]
    protected $namespace = 'favorites/v1';

    private const int PER_PAGE_MAX     = 50;
    private const int PER_PAGE_DEFAULT = 4;

    /** Offsets beyond this are refused: far more favorites than anyone has. */
    private const int OFFSET_MAX = 500_000;

    // One per-user bucket across add/remove/toggle, so rotating endpoints
    // doesn't triple the budget; 256 an hour covers any real browsing.
    private const int WRITE_RATE_LIMIT_MAX    = 256;
    private const int WRITE_RATE_LIMIT_WINDOW = HOUR_IN_SECONDS;

    public function __construct(private readonly FavoritesService $service) {}

    #[\Override]
    public function registerRoutes(): void
    {
        $idArg = [
            'type'              => 'integer',
            'validate_callback' => RestArg::intRange(1, PHP_INT_MAX, __('Post ID', 'starwishx')),
        ];

        register_rest_route($this->namespace, '/favorites', [
            'methods'             => 'GET',
            'callback'            => [$this, 'getFavorites'],
            'permission_callback' => [$this, 'checkLoggedInWithNonce'],
            'args'                => [
                'offset'   => [
                    'type'              => 'integer',
                    'default'           => 0,
                    'validate_callback' => RestArg::intRange(0, self::OFFSET_MAX, __('Offset', 'starwishx')),
                ],
                'per_page' => [
                    'type'              => 'integer',
                    'default'           => self::PER_PAGE_DEFAULT,
                    'validate_callback' => RestArg::intRange(1, self::PER_PAGE_MAX, __('Per page', 'starwishx')),
                ],
            ],
        ]);

        register_rest_route($this->namespace, '/favorites/(?P<id>\d+)', [
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'addFavorite'],
                'permission_callback' => [$this, 'checkLoggedInWithNonce'],
                'args'                => ['id' => $idArg],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [$this, 'removeFavorite'],
                'permission_callback' => [$this, 'checkLoggedInWithNonce'],
                'args'                => ['id' => $idArg],
            ],
        ]);

        register_rest_route($this->namespace, '/favorites/toggle/(?P<id>\d+)', [
            'methods'             => 'POST',
            'callback'            => [$this, 'toggleFavorite'],
            'permission_callback' => [$this, 'checkLoggedInWithNonce'],
            'args'                => ['id' => $idArg],
        ]);
    }

    public function getFavorites(WP_REST_Request $request): WP_REST_Response
    {
        $userId = get_current_user_id();

        return $this->success([
            'items' => $this->service->getUserFavorites(
                $userId,
                (int) $request->get_param('per_page'),
                (int) $request->get_param('offset')
            ),
            'total' => $this->service->countUserFavorites($userId),
        ]);
    }

    public function addFavorite(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->write($request, fn(int $userId, int $postId): true|WP_Error
            => $this->service->addFavorite($userId, $postId));
    }

    /** No check on the post: a favorite whose post went private or into the trash can still go. */
    public function removeFavorite(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->write($request, function (int $userId, int $postId): bool|WP_Error {
            $removed = $this->service->removeFavorite($userId, $postId);
            return is_wp_error($removed) ? $removed : false;
        });
    }

    public function toggleFavorite(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->write($request, fn(int $userId, int $postId): bool|WP_Error
            => $this->service->toggleFavorite($userId, $postId));
    }

    /**
     * The three writes: rate limit, then the change, answering whether the
     * post is a favorite now or the error with its status.
     *
     * @param Closure(int, int): (bool|WP_Error) $change Gets the user and post ids, returns the new state.
     */
    private function write(WP_REST_Request $request, Closure $change): WP_REST_Response|WP_Error
    {
        $userId = get_current_user_id();

        $rateLimited = $this->rateLimit(
            'favorites_write',
            $userId,
            self::WRITE_RATE_LIMIT_MAX,
            self::WRITE_RATE_LIMIT_WINDOW,
            __('Favorites changes', 'starwishx')
        );
        if ($rateLimited !== null) {
            return $rateLimited;
        }

        $isFavorite = $change($userId, (int) $request->get_param('id'));
        if (is_wp_error($isFavorite)) {
            return $this->mapServiceError($isFavorite, ['forbidden' => 403, 'db_error' => 500]);
        }

        return $this->success([
            'success'    => true,
            'isFavorite' => $isFavorite,
        ]);
    }
}
