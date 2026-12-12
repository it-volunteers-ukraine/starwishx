<?php

/**
 * The favorites table ({prefix}launchpad_favorites, created by
 * Launchpad\Data\Migrations\CreateLaunchpadTables): one row per user and
 * favorited post. UNIQUE (user_id, object_id, object_type).
 *
 * Only posts are favorited (object_type 'post'); every query says so.
 *
 * A user's ids are read once per request (getFavoriteIds()) and kept: the
 * page's hydration, the listing's cards and each project card's heart all
 * ask, and isFavorite() answers from the same list. Writes forget them.
 *
 * File: inc/favorites/Data/FavoritesRepository.php
 */

declare(strict_types=1);

namespace Favorites\Data;

use WP_Post;
use WP_Query;

final class FavoritesRepository
{
    private const string OBJECT_TYPE = 'post';

    /** @var array<int, list<int>> Each user's favorite ids, newest first: this request's reads. */
    private array $idsByUser = [];

    private function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'launchpad_favorites';
    }

    /**
     * All the user's favorite post ids, newest first, whatever the posts'
     * status (the hearts only ask "is this one in?"). One query per user
     * and request.
     *
     * @return list<int>
     */
    public function getFavoriteIds(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        if (!isset($this->idsByUser[$userId])) {
            global $wpdb;

            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT object_id FROM {$this->table()}
                 WHERE user_id = %d AND object_type = %s
                 ORDER BY created_at DESC, id DESC",
                $userId,
                self::OBJECT_TYPE
            ));

            $this->idsByUser[$userId] = array_map(intval(...), $ids);
        }

        return $this->idsByUser[$userId];
    }

    public function isFavorite(int $userId, int $postId): bool
    {
        return in_array($postId, $this->getFavoriteIds($userId), true);
    }

    /**
     * A page of the user's favorite posts that are published, newest first.
     * countFavorites() counts the same rows, so pages and totals agree.
     *
     * @return list<WP_Post>
     */
    public function getFavoritesWithPosts(int $userId, int $limit, int $offset = 0): array
    {
        global $wpdb;

        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT f.object_id FROM {$this->table()} f
             INNER JOIN {$wpdb->posts} p ON p.ID = f.object_id AND p.post_status = 'publish'
             WHERE f.user_id = %d AND f.object_type = %s
             ORDER BY f.created_at DESC, f.id DESC
             LIMIT %d OFFSET %d",
            $userId,
            self::OBJECT_TYPE,
            $limit,
            $offset
        ));

        if ($ids === []) {
            return [];
        }

        // Not the home page's query: without ignore_sticky_posts WordPress
        // treats a post__in query as is_home and adds every sticky post.
        $query = new WP_Query([
            'post__in'               => array_map(intval(...), $ids),
            'post_type'              => 'any',
            'post_status'            => 'publish',
            'orderby'                => 'post__in',
            'posts_per_page'         => count($ids),
            'ignore_sticky_posts'    => true,
            'no_found_rows'          => true,
            'update_post_term_cache' => false,
        ]);

        // The cards' thumbnails in one query, not one per card.
        update_post_thumbnail_cache($query);

        /** @var list<WP_Post> */
        return $query->posts;
    }

    /** How many of the user's favorite posts are published: the list's total. */
    public function countFavorites(int $userId): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table()} f
             INNER JOIN {$wpdb->posts} p ON p.ID = f.object_id AND p.post_status = 'publish'
             WHERE f.user_id = %d AND f.object_type = %s",
            $userId,
            self::OBJECT_TYPE
        ));
    }

    /**
     * Add a favorite. One atomic statement: a favorite that is already
     * there is left alone, so two quick clicks can't collide on the
     * UNIQUE key. False only when the database fails.
     */
    #[\NoDiscard('a failed write is only reported when the result is acted on')]
    public function addFavorite(int $userId, int $postId): bool
    {
        global $wpdb;

        unset($this->idsByUser[$userId]);

        $result = $wpdb->query($wpdb->prepare(
            "INSERT INTO {$this->table()} (user_id, object_id, object_type, created_at)
             VALUES (%d, %d, %s, %s)
             ON DUPLICATE KEY UPDATE id = id",
            $userId,
            $postId,
            self::OBJECT_TYPE,
            current_time('mysql')
        ));

        return $result !== false;
    }

    /**
     * Remove a favorite; one that isn't there is fine. False only when the
     * database fails.
     */
    #[\NoDiscard('a failed write is only reported when the result is acted on')]
    public function removeFavorite(int $userId, int $postId): bool
    {
        global $wpdb;

        unset($this->idsByUser[$userId]);

        $result = $wpdb->delete(
            $this->table(),
            ['user_id' => $userId, 'object_id' => $postId, 'object_type' => self::OBJECT_TYPE],
            ['%d', '%d', '%s']
        );

        return $result !== false;
    }

    /**
     * SQL selecting the user's favorite post ids, to embed as a subquery
     * (`... IN (<sql>)`) - the listing's "Favorites" filter
     * (Listing\Filters\FavoritesFilter). Prepared; the table stays this
     * class's business.
     */
    public function postIdsSql(int $userId): string
    {
        global $wpdb;

        return $wpdb->prepare(
            "SELECT object_id FROM {$this->table()}
             WHERE user_id = %d AND object_type = %s",
            $userId,
            self::OBJECT_TYPE
        );
    }

    /**
     * How many of the user's favorite posts are among the ids $idsSql
     * selects - a subquery built elsewhere (the listing's filtered-ID SQL,
     * TermCountingService::filteredIdsSql()), embedded, never run alone.
     * Kept out of prepare(): the subquery is already prepared and may carry
     * literal % (LIKE patterns).
     */
    public function countAmong(int $userId, string $idsSql): int
    {
        if ($idsSql === '') {
            return 0;
        }

        global $wpdb;

        $sql = $wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table()}
             WHERE user_id = %d AND object_type = %s
             AND object_id IN ",
            $userId,
            self::OBJECT_TYPE
        ) . "({$idsSql})";

        return (int) $wpdb->get_var($sql);
    }

    /** A deleted post leaves no favorites behind. */
    public function deleteByPost(int $postId): void
    {
        global $wpdb;

        $this->idsByUser = [];
        $wpdb->delete(
            $this->table(),
            ['object_id' => $postId, 'object_type' => self::OBJECT_TYPE],
            ['%d', '%s']
        );
    }

    /** A deleted user leaves no favorites behind. */
    public function deleteByUser(int $userId): void
    {
        global $wpdb;

        unset($this->idsByUser[$userId]);
        $wpdb->delete($this->table(), ['user_id' => $userId], ['%d']);
    }
}
