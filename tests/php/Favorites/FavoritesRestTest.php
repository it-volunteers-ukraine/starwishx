<?php

/**
 * favorites/v1 as the stores call it (wp_rest nonce): adding and removing a
 * favorite (both idempotent, so a stale tab gets what it shows), the
 * Launchpad panel's list and its total, who may call, which posts may be
 * favorited, and the shared rate limit.
 *
 * The table is Launchpad's migration's (CreateLaunchpadTables), created
 * once for the class: the WP test suite only turns CREATE TABLE into a
 * temporary table inside a test's transaction.
 *
 * File: tests/php/Favorites/FavoritesRestTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Favorites;

use Launchpad\Data\Migrations\CreateLaunchpadTables;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

final class FavoritesRestTest extends WP_UnitTestCase
{
    public static function wpSetUpBeforeClass(): void
    {
        CreateLaunchpadTables::run();
    }

    #[\Override]
    public function set_up(): void
    {
        parent::set_up();
        wp_set_current_user(0);

        // Routes register on rest_api_init: a fresh server per test.
        global $wp_rest_server;
        $wp_rest_server = null;
        rest_get_server();
    }

    #[\Override]
    public function tear_down(): void
    {
        global $wp_rest_server;
        $wp_rest_server = null;
        parent::tear_down();
    }

    private function subscriber(): int
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($userId);
        return $userId;
    }

    /** @param array<string, mixed> $args */
    private function post(array $args = []): int
    {
        return self::factory()->post->create($args + ['post_status' => 'publish']);
    }

    /**
     * A favorites/v1 request as the stores send it.
     *
     * @param array<string, mixed> $query
     */
    private function rest(string $method, string $route, array $query = [], bool $nonce = true): WP_REST_Response
    {
        $request = new WP_REST_Request($method, '/favorites/v1/' . $route);
        if ($nonce) {
            $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
        }
        $request->set_query_params($query);
        return rest_do_request($request);
    }

    /** The WP error code of a response ('' for a success). */
    private static function code(WP_REST_Response $response): string
    {
        $data = $response->get_data();
        return is_array($data) && is_string($data['code'] ?? null) ? $data['code'] : '';
    }

    /** @return list<int> */
    private static function ids(int $userId): array
    {
        return \favorites()->repository()->getFavoriteIds($userId);
    }

    public function test_adding_twice_keeps_one_favorite(): void
    {
        $userId = $this->subscriber();
        $postId = $this->post();

        $first = $this->rest('POST', "favorites/{$postId}");
        $again = $this->rest('POST', "favorites/{$postId}");

        $this->assertSame(['success' => true, 'isFavorite' => true], $first->get_data());
        $this->assertSame(200, $again->get_status());
        $this->assertSame([$postId], self::ids($userId));
    }

    public function test_removing_twice_is_harmless(): void
    {
        $userId = $this->subscriber();
        $postId = $this->post();
        $this->rest('POST', "favorites/{$postId}");

        $first = $this->rest('DELETE', "favorites/{$postId}");
        $again = $this->rest('DELETE', "favorites/{$postId}");

        $this->assertSame(['success' => true, 'isFavorite' => false], $first->get_data());
        $this->assertSame(['success' => true, 'isFavorite' => false], $again->get_data());
        $this->assertSame([], self::ids($userId));
    }

    /**
     * Two tabs, both open before either changed anything: the first adds,
     * the second (still showing "not a favorite") adds too. Asking for what
     * the page shows, not "flip it", keeps the favorite.
     */
    public function test_a_stale_page_gets_what_it_shows(): void
    {
        $userId = $this->subscriber();
        $postId = $this->post();

        $this->rest('POST', "favorites/{$postId}");
        $stale = $this->rest('POST', "favorites/{$postId}");

        $this->assertTrue($stale->get_data()['isFavorite']);
        $this->assertSame([$postId], self::ids($userId));
    }

    public function test_there_is_no_toggle_route(): void
    {
        $this->subscriber();
        $postId = $this->post();

        $this->assertSame(404, $this->rest('POST', "favorites/toggle/{$postId}")->get_status());
    }

    public function test_a_favorite_whose_post_was_unpublished_can_be_removed(): void
    {
        $userId = $this->subscriber();
        $postId = $this->post();
        $this->rest('POST', "favorites/{$postId}");
        wp_update_post(['ID' => $postId, 'post_status' => 'draft']);

        $removed = $this->rest('DELETE', "favorites/{$postId}");

        $this->assertSame(['success' => true, 'isFavorite' => false], $removed->get_data());
        $this->assertSame([], self::ids($userId));
    }

    public function test_only_public_published_posts_can_be_added(): void
    {
        $userId = $this->subscriber();
        $draft  = $this->post(['post_status' => 'draft']);
        $menu   = $this->post(['post_type' => 'nav_menu_item']);

        foreach ([$draft, $menu] as $postId) {
            $response = $this->rest('POST', "favorites/{$postId}");
            $this->assertSame(403, $response->get_status(), "post {$postId}");
            $this->assertSame('forbidden', self::code($response));
        }
        $this->assertSame([], self::ids($userId));
    }

    public function test_a_missing_post_is_not_found(): void
    {
        $this->subscriber();

        $response = $this->rest('POST', 'favorites/999999');

        $this->assertSame(404, $response->get_status());
        $this->assertSame('not_found', self::code($response));
    }

    public function test_a_guest_is_refused(): void
    {
        $postId = $this->post();

        $response = $this->rest('POST', "favorites/{$postId}");

        $this->assertSame(401, $response->get_status());
        $this->assertSame('not_authenticated', self::code($response));
    }

    public function test_a_request_without_the_nonce_is_refused(): void
    {
        $this->subscriber();
        $postId = $this->post();

        $response = $this->rest('POST', "favorites/{$postId}", nonce: false);

        $this->assertSame(403, $response->get_status());
        $this->assertSame('rest_cookie_invalid_nonce', self::code($response));
    }

    public function test_the_list_is_newest_first_in_plain_text(): void
    {
        $this->subscriber();
        $older = $this->post([
            'post_title'   => 'Tom & Jerry - live',
            'post_excerpt' => '', // the factory fills one in
            'post_content' => '<p>Fish &amp; chips</p>',
        ]);
        $newer = $this->post();
        // The same second: the later favorite still comes first.
        $this->rest('POST', "favorites/{$older}");
        $this->rest('POST', "favorites/{$newer}");

        $data = $this->rest('GET', 'favorites', ['per_page' => 10])->get_data();

        $this->assertSame([$newer, $older], array_column($data['items'], 'id'));
        $this->assertSame("Tom & Jerry \u{2013} live", $data['items'][1]['title']);
        $this->assertSame('Fish & chips', $data['items'][1]['excerpt']);
    }

    public function test_the_total_counts_only_what_the_list_shows(): void
    {
        $this->subscriber();
        $shown  = $this->post();
        $hidden = $this->post();
        $this->rest('POST', "favorites/{$shown}");
        $this->rest('POST', "favorites/{$hidden}");
        wp_update_post(['ID' => $hidden, 'post_status' => 'draft']);

        $data = $this->rest('GET', 'favorites', ['per_page' => 1])->get_data();

        $this->assertSame([$shown], array_column($data['items'], 'id'));
        $this->assertSame(1, $data['total']);
        $this->assertSame(1, \favorites()->service()->countUserFavorites(get_current_user_id()));
    }

    public function test_sticky_posts_stay_out_of_the_list(): void
    {
        $this->subscriber();
        $favorite = $this->post();
        stick_post($this->post());
        $this->rest('POST', "favorites/{$favorite}");

        $data = $this->rest('GET', 'favorites')->get_data();

        $this->assertSame([$favorite], array_column($data['items'], 'id'));
    }

    public function test_the_list_pages_by_offset(): void
    {
        $this->subscriber();
        $posts = [];
        for ($i = 0; $i < 4; $i++) {
            $posts[] = $postId = $this->post();
            $this->rest('POST', "favorites/{$postId}");
        }
        [$oldest, $second, $third, $newest] = $posts;

        // The panel showed the newest two, then removed one of them: it asks
        // for what comes after the one it still shows.
        $this->rest('DELETE', "favorites/{$newest}");
        $data = $this->rest('GET', 'favorites', ['offset' => 1, 'per_page' => 2])->get_data();

        $this->assertSame([$second, $oldest], array_column($data['items'], 'id'));
        $this->assertSame(3, $data['total']);
        $this->assertNotContains($third, array_column($data['items'], 'id'));
    }

    public function test_an_offset_past_the_limit_is_refused(): void
    {
        $this->subscriber();

        $response = $this->rest('GET', 'favorites', ['offset' => PHP_INT_MAX, 'per_page' => 50]);

        $this->assertSame(422, $response->get_status());
        $this->assertSame('invalid_data', self::code($response));
    }

    public function test_a_failed_save_is_reported(): void
    {
        global $wpdb;
        $userId = $this->subscriber();
        $postId = $this->post();
        // The insert fails as a lost connection would.
        add_filter('query', static fn(string $query): string => str_starts_with(ltrim($query), 'INSERT INTO ' . $wpdb->prefix . 'launchpad_favorites')
            ? 'INSERT INTO no_such_table VALUES (1)'
            : $query);
        $suppressed = $wpdb->suppress_errors(true);

        $response = $this->rest('POST', "favorites/{$postId}");

        $wpdb->suppress_errors($suppressed);
        $this->assertSame(500, $response->get_status());
        $this->assertSame('db_error', self::code($response));
        $this->assertSame([], self::ids($userId));
    }

    public function test_deleting_the_post_deletes_its_favorites(): void
    {
        $userId = $this->subscriber();
        $postId = $this->post();
        $this->rest('POST', "favorites/{$postId}");

        wp_delete_post($postId, true);

        $this->assertSame([], self::ids($userId));
    }

    public function test_writes_share_one_rate_limit(): void
    {
        $this->subscriber();
        $postId = $this->post();

        // 256 per hour across add and remove.
        for ($i = 0; $i < 256; $i++) {
            $method = $i % 2 === 0 ? 'POST' : 'DELETE';
            $this->assertSame(200, $this->rest($method, "favorites/{$postId}")->get_status(), "request {$i}");
        }
        $limited = $this->rest('POST', "favorites/{$postId}");

        $this->assertSame(429, $limited->get_status());
        $this->assertSame('rate_limited', self::code($limited));
        $this->assertStringStartsWith('Favorites changes limit reached.', $limited->get_data()['message']);
        // Reading has no limit.
        $this->assertSame(200, $this->rest('GET', 'favorites')->get_status());
    }
}
