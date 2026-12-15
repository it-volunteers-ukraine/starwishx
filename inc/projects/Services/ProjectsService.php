<?php

/**
 * Projects — Data Service
 *
 * Handles data fetching for single project pages.
 * File: inc/projects/Services/ProjectsService.php
 */

declare(strict_types=1);

namespace Projects\Services;

use Favorites\Data\FavoritesRepository;
use WP_Post;
use WP_Query;

final readonly class ProjectsService
{
    public function __construct(private ?FavoritesRepository $favoritesRepo = null) {}

    /**
     * Get view data for a single project post.
     *
     * @return array{title: string, description: string, excerpt: string, opportunities_info: mixed, ngo_info: mixed}
     */
    public function getViewData(int $postId): array
    {
        return [
            'title'              => get_the_title($postId),
            'description'        => apply_filters('the_content', get_post($postId)->post_content ?? ''),
            'excerpt'            => get_the_excerpt($postId),
            'opportunities_info' => sw_get_field('opportunities_info', $postId),
            'ngo_info'           => sw_get_field('ngo_info', $postId),
        ];
    }

    /**
     * The cards of the project's related opportunities and NGOs, published
     * only, in the editor's order.
     *
     * Both lists load together: their posts, images and authors are one batch
     * each, however many cards there are.
     *
     * @param int $userId Current user ID for favorite status (0 = guest)
     * @return array{opportunities: list<array<string, mixed>>, ngos: list<array<string, mixed>>}
     */
    public function getRelatedCards(int $projectId, int $userId = 0): array
    {
        $opportunities = self::relatedIds('opportunities', $projectId);
        $ngos          = self::relatedIds('ngo', $projectId);
        $posts         = self::loadPosts([...$opportunities, ...$ngos]);

        $cards = fn(array $ids, string $postType): array => array_values(array_map(
            fn(WP_Post $post): array => $this->card($post, $userId),
            array_filter(
                $posts,
                static fn(WP_Post $post): bool => $post->post_type === $postType && in_array($post->ID, $ids, true)
            )
        ));

        return [
            'opportunities' => $cards($opportunities, 'opportunity'),
            'ngos'          => $cards($ngos, 'ngo'),
        ];
    }

    /**
     * The post ids in one of the project's relationship fields. SCF returns
     * posts or ids, depending on the field's settings.
     *
     * @return list<int>
     */
    private static function relatedIds(string $field, int $projectId): array
    {
        $items = sw_get_field($field, $projectId);

        return is_array($items)
            ? array_values(array_map(
                static fn(mixed $item): int => $item instanceof WP_Post ? $item->ID : (int) $item,
                $items
            ))
            : [];
    }

    /**
     * The posts, in the order of `$ids`, with everything card() reads already
     * in the cache.
     *
     * @param list<int> $ids
     * @return list<WP_Post>
     */
    private static function loadPosts(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        // get_posts()'s defaults, kept as a WP_Query so the thumbnails can be
        // primed from it.
        $query = new WP_Query([
            'post_type'           => ['opportunity', 'ngo'],
            'post__in'            => $ids,
            'orderby'             => 'post__in',
            'posts_per_page'      => count($ids),
            'post_status'         => 'publish',
            'ignore_sticky_posts' => true,
            'no_found_rows'       => true,
            'suppress_filters'    => true,
        ]);

        /** @var list<WP_Post> $posts */
        $posts = $query->posts;

        // Every card's thumbnail in one query. Not new WP_Query(['posts' => ...]):
        // 'posts' isn't a query var, so that ran a query of its own (the
        // latest blog posts) and primed their thumbnails instead.
        update_post_thumbnail_cache($query);
        // get_the_excerpt() loads each post's author on its own.
        cache_users(array_map(intval(...), array_column($posts, 'post_author')));

        return $posts;
    }

    /**
     * One related post's card: ProjectCard in inc/projects/Assets/types.ts.
     *
     * @return array<string, mixed>
     */
    private function card(WP_Post $post, int $userId): array
    {
        $card = [
            'id'         => $post->ID,
            'title'      => html_entity_decode(get_the_title($post)),
            'url'        => get_permalink($post),
            'excerpt'    => get_the_excerpt($post),
            'thumbnail'  => get_the_post_thumbnail_url($post, 'medium') ?: '',
            'date'       => get_the_date('', $post),
            'isFavorite' => $userId > 0 && $this->favoritesRepo?->isFavorite($userId, $post->ID) === true,
        ];

        return $post->post_type !== 'ngo' ? $card : [
            ...$card,
            'ngoEmail' => sw_get_field('ngo_email', $post->ID),
            'ngoSite'  => sw_get_field('ngo_site', $post->ID),
        ];
    }
}
