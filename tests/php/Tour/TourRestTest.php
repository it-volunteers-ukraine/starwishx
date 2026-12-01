<?php

/**
 * tour/v1 as the store calls it (JSON body, wp_rest nonce): the record of
 * finished tours in user meta (TourProgress), who may call, the tourId
 * allowlist, and the shared rate limit (AbstractApiController::rateLimit()).
 *
 * File: tests/php/Tour/TourRestTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Tour;

use InvalidArgumentException;
use Tour\Contracts\ScenarioInterface;
use Tour\Enums\TourProgress;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

final class TourRestTest extends WP_UnitTestCase
{
    private const string INTRO = 'launchpad-intro';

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

    /**
     * A tour/v1 request as the store sends it.
     *
     * @param array<string, mixed> $body
     */
    private function rest(string $method, string $route, array $body = [], bool $nonce = true): WP_REST_Response
    {
        $request = new WP_REST_Request($method, '/tour/v1/' . $route);
        if ($nonce) {
            $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
        }
        if ($body !== []) {
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode($body));
        }
        return rest_do_request($request);
    }

    /** The WP error code of a response ('' for a success). */
    private static function code(WP_REST_Response $response): string
    {
        $data = $response->get_data();
        return is_array($data) && is_string($data['code'] ?? null) ? $data['code'] : '';
    }

    public function test_complete_records_the_tour_once(): void
    {
        $userId = $this->subscriber();

        $first = $this->rest('POST', 'complete', ['tourId' => self::INTRO]);
        $again = $this->rest('POST', 'complete', ['tourId' => self::INTRO]);

        $this->assertSame(200, $first->get_status());
        $this->assertSame(['completed' => [self::INTRO]], $again->get_data());
        $this->assertSame([self::INTRO], TourProgress::COMPLETED->read($userId));
        $this->assertSame([], TourProgress::DISMISSED->read($userId));
    }

    public function test_dismiss_records_the_tour(): void
    {
        $userId = $this->subscriber();

        $response = $this->rest('POST', 'dismiss', ['tourId' => self::INTRO]);

        $this->assertSame(['dismissed' => [self::INTRO]], $response->get_data());
        $this->assertSame([self::INTRO], TourProgress::DISMISSED->read($userId));
    }

    public function test_reset_forgets_both_and_keeps_other_tours(): void
    {
        $userId = $this->subscriber();
        update_user_meta($userId, TourProgress::COMPLETED->value, [self::INTRO, 'opportunity-form']);
        update_user_meta($userId, TourProgress::DISMISSED->value, [self::INTRO]);

        $response = $this->rest('POST', 'reset', ['tourId' => self::INTRO]);

        $this->assertSame(['completed' => ['opportunity-form'], 'dismissed' => []], $response->get_data());
        $this->assertSame(['opportunity-form'], TourProgress::COMPLETED->read($userId));
    }

    public function test_the_hydrated_flags_follow_the_record(): void
    {
        $userId = $this->subscriber();
        $this->rest('POST', 'dismiss', ['tourId' => self::INTRO]);

        $intro = \tour()->buildScenarioData($userId)[self::INTRO];

        $this->assertFalse($intro['completed']);
        $this->assertTrue($intro['dismissed']);
    }

    public function test_an_unknown_tour_is_refused(): void
    {
        $userId = $this->subscriber();

        $response = $this->rest('POST', 'complete', ['tourId' => 'made-up']);

        $this->assertSame(422, $response->get_status());
        $this->assertSame('invalid_data', self::code($response));
        $this->assertSame('Unknown tour.', $response->get_data()['data']['field_errors']['tourId'] ?? null);
        $this->assertSame('', get_user_meta($userId, TourProgress::COMPLETED->value, true));
    }

    public function test_a_missing_tour_id_is_refused(): void
    {
        $this->subscriber();

        $response = $this->rest('POST', 'complete', ['tourId' => '']);

        $this->assertSame(422, $response->get_status());
        $this->assertSame('invalid_data', self::code($response));
    }

    public function test_a_guest_is_refused(): void
    {
        $response = $this->rest('POST', 'complete', ['tourId' => self::INTRO]);

        $this->assertSame(401, $response->get_status());
        $this->assertSame('not_authenticated', self::code($response));
    }

    public function test_a_request_without_the_nonce_is_refused(): void
    {
        $this->subscriber();

        $response = $this->rest('POST', 'complete', ['tourId' => self::INTRO], nonce: false);

        $this->assertSame(403, $response->get_status());
        $this->assertSame('rest_cookie_invalid_nonce', self::code($response));
    }

    public function test_the_stored_list_keeps_the_newest_hundred(): void
    {
        $userId = $this->subscriber();
        $old = array_map(static fn(int $i): string => "old-{$i}", range(1, 100));
        update_user_meta($userId, TourProgress::COMPLETED->value, $old);

        $stored = TourProgress::COMPLETED->add($userId, self::INTRO);

        $this->assertCount(100, $stored);
        $this->assertSame('old-2', $stored[0]);
        $this->assertSame(self::INTRO, array_last($stored));
        $this->assertSame($stored, TourProgress::COMPLETED->read($userId));
    }

    public function test_corrupted_meta_reads_as_empty(): void
    {
        $userId = $this->subscriber();
        update_user_meta($userId, TourProgress::COMPLETED->value, 'launchpad-intro');
        update_user_meta($userId, TourProgress::DISMISSED->value, [self::INTRO, 42, null]);

        $this->assertSame([], TourProgress::COMPLETED->read($userId));
        $this->assertSame([self::INTRO], TourProgress::DISMISSED->read($userId));
        $this->assertSame(['completed' => [self::INTRO]], $this->rest('POST', 'complete', ['tourId' => self::INTRO])->get_data());
    }

    public function test_state_writes_share_one_rate_limit(): void
    {
        $this->subscriber();

        // 60 per hour across complete, dismiss and reset.
        for ($i = 0; $i < 60; $i++) {
            $route = ['complete', 'dismiss', 'reset'][$i % 3];
            $this->assertSame(200, $this->rest('POST', $route, ['tourId' => self::INTRO])->get_status(), "request {$i}");
        }
        $limited = $this->rest('POST', 'complete', ['tourId' => self::INTRO]);

        $this->assertSame(429, $limited->get_status());
        $this->assertSame('rate_limited', self::code($limited));
        $this->assertStringStartsWith('Tour changes limit reached.', $limited->get_data()['message']);
        // Fetching has its own bucket.
        $this->assertSame(200, $this->rest('GET', 'scenarios')->get_status());
    }

    public function test_scenarios_follow_the_role(): void
    {
        $userId = $this->subscriber();
        $this->assertSame([self::INTRO], array_keys($this->rest('GET', 'scenarios')->get_data()['scenarios']));

        new \WP_User($userId)->set_role('contributor');

        $this->assertSame(['opportunity-form'], array_keys($this->rest('GET', 'scenarios')->get_data()['scenarios']));
    }

    public function test_a_scenario_registers_under_its_own_id(): void
    {
        $scenario = $this->createStub(ScenarioInterface::class);
        $scenario->method('getId')->willReturn('stub-tour');

        $this->expectException(InvalidArgumentException::class);
        \tour()->registry()->register('another-id', $scenario);
    }
}
