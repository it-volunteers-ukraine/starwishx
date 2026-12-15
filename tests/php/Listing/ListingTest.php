<?php

/**
 * The opportunities listing: listing/v1/search pages (what each holds, the
 * total, facets on the first only), and the markup of the filters and the
 * grid.
 *
 * File: tests/php/Listing/ListingTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Listing;

use Launchpad\Data\Migrations\CreateCountriesTable;
use Launchpad\Data\Migrations\CreateLaunchpadTables;
use Launchpad\Data\Migrations\CreateOpportunityCountriesTable;
use Launchpad\Data\Migrations\CreateOpportunityDetailsTable;
use Listing\Core\QueryBuilder;
use Starwishx\Tests\Support\ChecksMarkup;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

final class ListingTest extends WP_UnitTestCase
{
    use ChecksMarkup;

    /** Once for the class: inside a test, CREATE TABLE makes a temporary one. */
    public static function wpSetUpBeforeClass(): void
    {
        CreateLaunchpadTables::run();
        CreateOpportunityDetailsTable::run();
        CreateCountriesTable::run();
        CreateOpportunityCountriesTable::run();
    }

    #[\Override]
    public function set_up(): void
    {
        parent::set_up();
        // From SCF's acf-json on a real site.
        register_post_type('opportunity', ['public' => true, 'has_archive' => true]);
        register_taxonomy('category-oportunities', 'opportunity', ['hierarchical' => true]);
        register_taxonomy('category-beneficiaries', 'opportunity', ['hierarchical' => true]);

        wp_set_current_user(0);
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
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

    /** @param array<string, mixed> $params */
    private function search(array $params = []): WP_REST_Response
    {
        $request = new WP_REST_Request('GET', '/listing/v1/search');
        $request->set_query_params($params);
        return rest_do_request($request);
    }

    private function opportunities(int $count, string $status = 'publish'): void
    {
        self::factory()->post->create_many($count, ['post_type' => 'opportunity', 'post_status' => $status]);
    }

    public function test_pages(): void
    {
        $this->opportunities(QueryBuilder::ITEMS_PER_PAGE + 2);
        $this->opportunities(1, 'draft');

        $first = $this->search()->get_data();
        $this->assertCount(QueryBuilder::ITEMS_PER_PAGE, $first['items']);
        $this->assertSame([QueryBuilder::ITEMS_PER_PAGE + 2, 2, 1], [$first['total'], $first['total_pages'], $first['page']]);
        $this->assertArrayHasKey('facets', $first);

        $second = $this->search(['page' => 2])->get_data();
        $this->assertCount(2, $second['items']);
        $this->assertSame($first['total'], $second['total']);
        $this->assertArrayNotHasKey('facets', $second);
        $this->assertSame([], array_intersect(array_column($first['items'], 'id'), array_column($second['items'], 'id')));
    }

    public function test_a_search_that_is_not_text_is_refused(): void
    {
        $this->assertSame(422, $this->search(['s' => ['a']])->get_status());
        $this->assertSame(422, $this->search(['page' => 0])->get_status());
    }

    /** The grid and the filters, as templates/…/archive-opportunity.php prints them. */
    public function test_markup(): void
    {
        $listing = \listing();
        $html = $listing->renderGrid();
        foreach ($listing->registry()->getAll() as $filter) {
            $html .= $filter->render();
        }
        $document = self::parse($html);

        $this->assertControlsAreNamed($document);
        $this->assertListsAreKeyed($document);
    }
}
