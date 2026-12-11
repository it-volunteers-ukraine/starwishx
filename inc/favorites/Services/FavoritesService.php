<?php

/**
 * The user's favorites: the Launchpad panel's cards and the three writes
 * behind favorites/v1 (FavoritesController).
 *
 * Writes answer true or a WP_Error the controller turns into a status:
 * `not_found` (404), `forbidden` (403), `db_error` (500). Adding needs a
 * post anyone may view (isFavoritable()); removing doesn't, so a favorite
 * whose post was since unpublished can still be taken out.
 *
 * File: inc/favorites/Services/FavoritesService.php
 */

declare(strict_types=1);

namespace Favorites\Services;

use Favorites\Data\FavoritesRepository;
use WP_Error;
use WP_Post;

final readonly class FavoritesService
{
    public function __construct(
        private FavoritesRepository $repository = new FavoritesRepository()
    ) {}

    public function getRepository(): FavoritesRepository
    {
        return $this->repository;
    }

    /**
     * A page of the user's favorite posts as the panel's cards
     * (FavoriteItem in inc/launchpad/Assets/types.ts). Text is plain: the
     * store prints it with data-wp-text, which would show entities as typed.
     *
     * @return list<array{id: int, title: string, excerpt: string, url: string, thumbnail: string, postType: string, postTypeLabel: string}>
     */
    public function getUserFavorites(int $userId, int $limit = 20, int $offset = 0): array
    {
        return array_map(
            static fn(WP_Post $post): array => [
                'id'            => $post->ID,
                'title'         => self::plainText(get_the_title($post)),
                'excerpt'       => self::excerpt($post),
                'url'           => (string) get_permalink($post),
                'thumbnail'     => (string) get_the_post_thumbnail_url($post, 'medium'),
                'postType'      => $post->post_type,
                'postTypeLabel' => self::postTypeLabel($post->post_type),
            ],
            $this->repository->getFavoritesWithPosts($userId, $limit, $offset)
        );
    }

    public function countUserFavorites(int $userId): int
    {
        return $this->repository->countFavorites($userId);
    }

    public function isFavorite(int $userId, int $postId): bool
    {
        return $this->repository->isFavorite($userId, $postId);
    }

    /**
     * May the post be favorited? Only one anyone may view: published, of a
     * public post type (not a menu item, a draft or a private post).
     */
    public function isFavoritable(int $postId): true|WP_Error
    {
        $post = get_post($postId);

        if (!$post instanceof WP_Post) {
            return new WP_Error('not_found', __('Post not found.', 'starwishx'));
        }

        if (!is_post_publicly_viewable($post)) {
            return new WP_Error('forbidden', __('Favorites are only allowed on published posts.', 'starwishx'));
        }

        return true;
    }

    #[\NoDiscard('a refused or failed favorite is only reported when the result is acted on')]
    public function addFavorite(int $userId, int $postId): true|WP_Error
    {
        $favoritable = $this->isFavoritable($postId);
        if (is_wp_error($favoritable)) {
            return $favoritable;
        }

        return $this->repository->addFavorite($userId, $postId) ? true : self::dbError();
    }

    #[\NoDiscard('a failed removal is only reported when the result is acted on')]
    public function removeFavorite(int $userId, int $postId): true|WP_Error
    {
        return $this->repository->removeFavorite($userId, $postId) === false ? self::dbError() : true;
    }

    /**
     * Add the favorite, or remove it when it's there. Removing first: when
     * a row goes, that's the answer, without reading first.
     *
     * @return bool|WP_Error Whether it's a favorite now.
     */
    #[\NoDiscard('a refused or failed toggle is only reported when the result is acted on')]
    public function toggleFavorite(int $userId, int $postId): bool|WP_Error
    {
        $removed = $this->repository->removeFavorite($userId, $postId);
        if ($removed === false) {
            return self::dbError();
        }
        if ($removed > 0) {
            return false;
        }

        $added = $this->addFavorite($userId, $postId);

        return is_wp_error($added) ? $added : true;
    }

    private static function dbError(): WP_Error
    {
        return new WP_Error('db_error', __('Your favorites could not be saved. Please try again.', 'starwishx'));
    }

    /**
     * The card's excerpt: the post's own, or the start of its text. Not
     * get_the_excerpt(), which runs the whole the_content chain (blocks,
     * embeds) for every card.
     */
    private static function excerpt(WP_Post $post): string
    {
        if (post_password_required($post)) {
            return '';
        }

        return ($post->post_excerpt ?: $post->post_content)
            |> excerpt_remove_blocks(...)
            |> strip_shortcodes(...)
            |> (static fn(string $text): string => wp_trim_words($text, 20, ' …'))
            |> self::plainText(...);
    }

    /** Text with its HTML entities (&#8211;, &amp;) turned back into characters. */
    private static function plainText(string $text): string
    {
        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** The card's post type badge. */
    private static function postTypeLabel(string $slug): string
    {
        return match ($slug) {
            'opportunity' => __('Opportunity', 'starwishx'),
            'project'     => __('Project', 'starwishx'),
            'post'        => __('Post', 'starwishx'),
            'page'        => __('Page', 'starwishx'),
            'news'        => __('News', 'starwishx'),
            default       => get_post_type_object($slug)?->labels->singular_name ?? ucfirst($slug),
        };
    }
}
