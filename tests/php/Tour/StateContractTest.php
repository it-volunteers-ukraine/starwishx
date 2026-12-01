<?php

/**
 * What PHP sends the tour store, as a shape (keys and value types), pinned
 * in tests/fixtures/tour-state.json:
 *
 * - `subscriber`, `contributor`: TourCore::getInitialState() for each role
 *   (each gets its own tour: launchpad-intro, opportunity-form);
 * - `scenarios`: what GET tour/v1/scenarios answers.
 *
 * The TS side checks its own types against the same file
 * (tests/ts/tour/contract.test.ts), so a field added, renamed or retyped
 * on one side - a step option in a scenario included - fails a test until
 * the other side follows.
 *
 *   UPDATE_FIXTURES=1 pnpm test:php   rewrites the fixture after a deliberate change
 *
 * File: tests/php/Tour/StateContractTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Tour;

use WP_REST_Request;
use WP_UnitTestCase;

final class StateContractTest extends WP_UnitTestCase
{
    private const string FIXTURE = STARWISHX_TESTS_THEME_DIR . '/tests/fixtures/tour-state.json';

    /** Keys and JSON value types: 'string', 'number', 'boolean', 'null', or a nested shape. */
    private static function shape(mixed $value): mixed
    {
        return match (true) {
            is_array($value) => array_map(self::shape(...), $value),
            is_string($value) => 'string',
            is_int($value), is_float($value) => 'number',
            is_bool($value) => 'boolean',
            $value === null => 'null',
            default => get_debug_type($value),
        };
    }

    public function test_what_php_sends_matches_the_contract(): void
    {
        $subscriber  = self::factory()->user->create(['role' => 'subscriber']);
        $contributor = self::factory()->user->create(['role' => 'contributor']);

        $subscriberState  = \tour()->getInitialState($subscriber);
        $contributorState = \tour()->getInitialState($contributor);
        $this->assertSame(['launchpad-intro'], array_keys($subscriberState['scenarios']));
        $this->assertSame(['opportunity-form'], array_keys($contributorState['scenarios']));

        wp_set_current_user($subscriber);
        $request = new WP_REST_Request('GET', '/tour/v1/scenarios');
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
        $response = rest_do_request($request);
        $this->assertSame(200, $response->get_status());

        $shape = self::shape([
            'subscriber'  => $subscriberState,
            'contributor' => $contributorState,
            'scenarios'   => $response->get_data(),
        ]);

        if (getenv('UPDATE_FIXTURES')) {
            file_put_contents(self::FIXTURE, wp_json_encode($shape, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        }

        $this->assertFileExists(self::FIXTURE, 'run once with UPDATE_FIXTURES=1');
        $this->assertSame(
            json_decode((string) file_get_contents(self::FIXTURE), true),
            $shape,
            'What PHP sends the tour store changed shape: update the TS types (inc/tour/Assets/types.ts), then UPDATE_FIXTURES=1.'
        );
    }
}
