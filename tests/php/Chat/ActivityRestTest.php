<?php

/**
 * chat/v1 as the store calls it (wp_rest nonce): reading the feed part by
 * part, marking as read, who may call, and arguments out of range.
 *
 * File: tests/php/Chat/ActivityRestTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Chat;

use Notifications\Data\Repositories\NotificationRepository;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

final class ActivityRestTest extends WP_UnitTestCase
{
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

    /** @param array<string, int|string> $query */
    private static function rest(string $method, string $route, array $query = [], bool $nonce = true): WP_REST_Response
    {
        $request = new WP_REST_Request($method, '/chat/v1/' . $route);
        if ($nonce) {
            $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
        }
        $request->set_query_params($query);
        return rest_do_request($request);
    }

    /**
     * Logs a subscriber in, with $count notifications.
     *
     * @return list<int> Their ids, newest first.
     */
    private static function subscriber(int $count): array
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($userId);

        return array_reverse(array_map(static fn(): int => self::notify($userId), range(1, $count)));
    }

    private static function notify(int $userId): int
    {
        return (int) new NotificationRepository()->create([
            'recipient_id' => $userId,
            'actor_id'     => 0,
            'type'         => 'comment_reply',
            'object_id'    => 1,
            'context'      => '{}',
        ]);
    }

    /** @return list<int> */
    private static function ids(WP_REST_Response $response): array
    {
        return array_column($response->get_data()['items'], 'id');
    }

    public function test_the_feed_is_read_part_by_part(): void
    {
        $ids = self::subscriber(17);

        $first = self::rest('GET', 'activity');
        $this->assertSame(200, $first->get_status());
        $this->assertSame(array_slice($ids, 0, 15), self::ids($first));
        $this->assertTrue($first->get_data()['hasMore']);
        $this->assertSame(17, $first->get_data()['unreadCount']);

        $next = self::rest('GET', 'activity', ['before' => (string) $ids[14]]);
        $this->assertSame(array_slice($ids, 15), self::ids($next));
        $this->assertFalse($next->get_data()['hasMore']);
    }

    /** @return array<string, array{array<string, string>, int}> */
    public static function arguments(): array
    {
        return [
            'the biggest id'  => [['before' => (string) PHP_INT_MAX], 200],
            'no such id'      => [['before' => '0'], 422],
            'not a number'    => [['before' => 'abc'], 422],
            'too many at once' => [['per_page' => '51'], 422],
        ];
    }

    /**
     * @dataProvider arguments
     * @param array<string, string> $query
     */
    public function test_arguments_are_checked(array $query, int $status): void
    {
        self::subscriber(1);
        $this->assertSame($status, self::rest('GET', 'activity', $query)->get_status());
    }

    public function test_marking_as_read(): void
    {
        $ids = self::subscriber(3);

        $one = self::rest('POST', "activity/{$ids[1]}/read");
        $this->assertSame(['unreadCount' => 2], $one->get_data());
        $this->assertSame([false, true, false], array_column(self::rest('GET', 'activity')->get_data()['items'], 'isRead'));
        $this->assertSame(404, self::rest('POST', "activity/{$ids[1]}/read")->get_status(), 'already read');

        $all = self::rest('POST', 'activity/read-all');
        $this->assertSame(['marked' => 2, 'unreadCount' => 0], $all->get_data());
        $this->assertSame(0, self::rest('GET', 'activity')->get_data()['unreadCount']);
    }

    public function test_notifications_of_others_are_out_of_reach(): void
    {
        $theirs = self::notify(self::factory()->user->create());
        $ids    = self::subscriber(1);

        $this->assertSame($ids, self::ids(self::rest('GET', 'activity')));
        $this->assertSame(404, self::rest('POST', "activity/{$theirs}/read")->get_status());
    }

    public function test_guests_and_calls_without_a_nonce_are_refused(): void
    {
        $this->assertSame(401, self::rest('GET', 'activity')->get_status());
        self::subscriber(1);
        $this->assertSame(403, self::rest('GET', 'activity', nonce: false)->get_status());
    }
}
