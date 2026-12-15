<?php

/**
 * Base for the Launchpad tests: the opportunity post type and its taxonomies
 * (SCF's acf-json registers them on a real site), the module's tables, ACF
 * stand-ins, users who may post, and launchpad/v1 calls as the store makes
 * them (JSON body, wp_rest nonce).
 *
 * A save opens its own transaction, which would end the one each test runs
 * in and leave its rows in the database. During a test it is a savepoint
 * instead: COMMIT and ROLLBACK mean the same for the save itself.
 *
 * File: tests/php/Launchpad/LaunchpadTestCase.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Launchpad;

use Launchpad\Data\Migrations\CreateCountriesTable;
use Launchpad\Data\Migrations\CreateOpportunityCountriesTable;
use Launchpad\Data\Migrations\CreateOpportunityDetailsTable;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

require_once __DIR__ . '/acf-stand-ins.php';

abstract class LaunchpadTestCase extends WP_UnitTestCase
{
    protected const string CATEGORIES    = 'category-oportunities';
    protected const string BENEFICIARIES = 'category-beneficiaries';

    private const array SAVEPOINTS = [
        'START TRANSACTION' => 'SAVEPOINT launchpad_save',
        'COMMIT'            => 'RELEASE SAVEPOINT launchpad_save',
        'ROLLBACK'          => 'ROLLBACK TO SAVEPOINT launchpad_save',
    ];

    /** Once for the class: inside a test, CREATE TABLE makes a temporary one. */
    public static function wpSetUpBeforeClass(): void
    {
        global $wpdb;
        CreateOpportunityDetailsTable::run();
        CreateCountriesTable::run();
        CreateOpportunityCountriesTable::run();
        // Made by hand on the site, with a fixed prefix; the second is a view
        // there, of a place's names.
        $wpdb->query('CREATE TABLE IF NOT EXISTS wp_opportunity_locations (
            post_id bigint(20) unsigned NOT NULL,
            katottg_code varchar(20) NOT NULL
        )');
        $wpdb->query('CREATE TABLE IF NOT EXISTS wp_v_opportunity_search (
            post_id bigint(20) unsigned NOT NULL,
            code varchar(20) NOT NULL,
            name_category_oblast varchar(255) NOT NULL,
            level tinyint NOT NULL,
            category varchar(20) NOT NULL
        )');
    }

    #[\Override]
    public function set_up(): void
    {
        parent::set_up();

        register_post_type('opportunity', ['public' => true, 'supports' => ['title', 'editor', 'author']]);
        register_taxonomy(self::CATEGORIES, 'opportunity', ['hierarchical' => true]);
        register_taxonomy(self::BENEFICIARIES, 'opportunity', ['hierarchical' => true]);

        wp_set_current_user(0);
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        add_filter('query', [self::class, 'savepoints']);

        // Routes register on rest_api_init: a fresh server per test.
        global $wp_rest_server;
        $wp_rest_server = null;
        rest_get_server();
    }

    #[\Override]
    public function tear_down(): void
    {
        remove_filter('query', [self::class, 'savepoints']); // the test's own ROLLBACK follows
        global $wp_rest_server;
        $wp_rest_server = null;
        parent::tear_down();
    }

    /** Filter callback for `query`. */
    public static function savepoints(string $query): string
    {
        return self::SAVEPOINTS[$query] ?? $query;
    }

    /** Log in as a contributor; with a name and a phone, so one who may post. */
    protected function contributor(bool $isComplete = true): int
    {
        $userId = self::factory()->user->create(['role' => 'contributor']);
        if ($isComplete) {
            update_user_meta($userId, 'first_name', 'Olena');
            update_user_meta($userId, 'phone', '+380501234567');
        }
        wp_set_current_user($userId);
        return $userId;
    }

    /** @param array<string, mixed> $args */
    protected function opportunity(array $args = []): int
    {
        return self::factory()->post->create([
            'post_type'   => 'opportunity',
            'post_status' => 'draft',
            'post_author' => get_current_user_id(),
            ...$args,
        ]);
    }

    /** A document as MediaService leaves it: uploaded, not claimed yet. */
    protected function upload(): int
    {
        $id = self::factory()->attachment->create([
            'post_mime_type' => 'application/pdf',
            'post_author'    => get_current_user_id(),
        ]);
        update_post_meta($id, '_launchpad_temp_upload', time());
        return $id;
    }

    /**
     * What the form sends, complete enough to be submitted for review.
     *
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    protected function form(array $changes = []): array
    {
        return [
            'title'         => 'A grant for small farms in the region',
            'company'       => 'Fund',
            'sourcelink'    => 'https://example.org/grant',
            'description'   => 'A description that is longer than the fifty characters the rules ask for.',
            'category'      => [self::factory()->term->create(['taxonomy' => self::CATEGORIES])],
            'beneficiaries' => [self::factory()->term->create(['taxonomy' => self::BENEFICIARIES])],
            ...$changes,
        ];
    }

    /**
     * A launchpad/v1 request with the current user's nonce: a JSON body, or
     * a query for GET.
     *
     * @param array<string, mixed> $params
     */
    protected function rest(string $method, string $route, array $params = []): WP_REST_Response
    {
        $request = new WP_REST_Request($method, '/launchpad/v1/' . $route);
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
        if ($method === 'GET') {
            $request->set_query_params($params);
        } else {
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode($params));
        }
        return rest_do_request($request);
    }

    /**
     * An error's status, code and the fields it names.
     *
     * @return array{int, string, list<string>}
     */
    protected static function refusal(WP_REST_Response $response): array
    {
        $data = $response->get_data();
        return [$response->get_status(), $data['code'] ?? '', array_keys($data['data']['field_errors'] ?? [])];
    }
}
