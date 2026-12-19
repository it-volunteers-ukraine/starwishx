<?php

/**
 * Favorites - Independent Module Core
 *
 * Manages the favorites feature lifecycle: REST API, state hydration,
 * cleanup hooks, and asset enqueueing.
 * Consumed by: Launchpad (dashboard panel), Listing (grid), Projects (cards),
 *              single-opportunity & single-project templates.
 *
 * Version: 0.7.6
 * Author: DevFrappe
 * Email: dev.frappe@proton.me
 * License: GPL v2 or later
 *
 * File: inc/favorites/Core/FavoritesCore.php
 */

declare(strict_types=1);

namespace Favorites\Core;

use Favorites\Api\FavoritesController;
use Favorites\Data\FavoritesRepository;
use Favorites\Services\FavoritesService;
use Shared\Build\AssetFile;
use WP_Post;

final class FavoritesCore
{
    private static ?self $instance = null;

    public static function instance(
        ?FavoritesRepository $repository = null,
        ?FavoritesService $service = null
    ): self {
        if (self::$instance === null) {
            $repository ??= new FavoritesRepository();
            self::$instance = new self($repository, $service ?? new FavoritesService($repository));
        }

        return self::$instance;
    }

    public static function reset(): void
    {
        self::$instance = null;
    }

    private function __construct(
        private readonly FavoritesRepository $repository,
        private readonly FavoritesService $service
    ) {
        $this->bootstrap();
    }

    private function bootstrap(): void
    {
        // REST API
        add_action('rest_api_init', [$this, 'registerRestRoutes']);

        // Data cleanup hooks
        add_action('delete_post', [$this, 'cleanupPostFavorites'], 10, 2);
        add_action('delete_user', [$this, 'cleanupUserFavorites']);

        // Asset enqueueing
        add_action('wp_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    public function registerRestRoutes(): void
    {
        new FavoritesController($this->service)->registerRoutes();
    }

    /**
     * Enqueue the favorites store JS and hydrate state.
     *
     * Centralizes what was previously duplicated across
     * LaunchpadCore, ProjectsCore, and ListingCore.
     */
    public function enqueueAssets(): void
    {
        // is_post_type_archive(), not is_archive('opportunities'): is_archive()
        // takes no arguments, so that call matched every archive on the site and
        // pulled this store onto /news/ and the taxonomy archives.
        $needsFavorites = is_page('launchpad')
            || is_post_type_archive('opportunity')
            || is_singular('opportunity')
            || is_singular('project');

        if (!$needsFavorites) {
            return;
        }

        // Register the script module
        if (function_exists('wp_register_script_module')) {
            $asset = AssetFile::read('assets/js/favorites-store.module.js', ['@wordpress/interactivity']);
            wp_register_script_module(
                '@starwishx/favorites',
                $asset['url'],
                $asset['dependencies'],
                $asset['version']
            );
            wp_enqueue_script_module('@starwishx/favorites');
        }

        // Hydrate state for logged-in users
        $userId = get_current_user_id();

        if ($userId > 0) {
            wp_interactivity_state('favorites', [
                'myFavoriteIds' => $this->repository->getFavoriteIds($userId),
                'config'        => [
                    'nonce'   => wp_create_nonce('wp_rest'),
                    'restUrl' => rest_url('favorites/v1/'),
                ],
            ]);
        }
    }

    // --- Public Accessors ---

    public function repository(): FavoritesRepository
    {
        return $this->repository;
    }

    public function service(): FavoritesService
    {
        return $this->service;
    }

    /**
     * Has the current user favorited the post? Answered from the ids the
     * repository read once for this request (the hydration's list).
     */
    public function isUserFavorite(int $postId): bool
    {
        return $this->repository->isFavorite(get_current_user_id(), $postId);
    }

    // --- Cleanup ---

    /** Revisions are never favorited: no query for each one deleted. */
    public function cleanupPostFavorites(int $postId, WP_Post $post): void
    {
        if ($post->post_type === 'revision') {
            return;
        }

        $this->repository->deleteByPost($postId);
    }

    public function cleanupUserFavorites(int $userId): void
    {
        $this->repository->deleteByUser($userId);
    }
}
