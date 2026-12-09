<?php

/**
 * DisplayQuery: the news archives' and search's per_page / sort contract,
 * read the same way from the query string and from news/v1/posts, and the
 * Source enum that tells the REST route what a card list is drawn from.
 *
 * File: tests/php/News/DisplayQueryTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\News;

use News\Core\DisplayQuery;
use News\Enums\OrderBy;
use News\Enums\SortOrder;
use News\Enums\Source;
use WP_Query;
use WP_REST_Request;
use WP_UnitTestCase;

final class DisplayQueryTest extends WP_UnitTestCase
{
    public function test_nothing_chosen_gives_the_defaults_and_no_url_params(): void
    {
        $display = DisplayQuery::fromQueryString([]);

        $this->assertSame(12, $display->perPage);
        $this->assertFalse($display->perPageChosen);
        $this->assertNull($display->orderBy);
        $this->assertNull($display->order);
        $this->assertSame([], $display->urlParams());
        $this->assertFalse($display->isCustomised());
        $this->assertSame(['posts_per_page' => 12], $display->queryArgs());
    }

    public function test_valid_choices_are_kept_and_normalised(): void
    {
        $display = DisplayQuery::fromQueryString(['per_page' => '4', 'sortby' => 'Title', 'order' => 'asc']);

        $this->assertSame(4, $display->perPage);
        $this->assertSame(OrderBy::TITLE, $display->orderBy);
        $this->assertSame(SortOrder::ASC, $display->order);
        $this->assertSame(['per_page' => 4, 'sortby' => 'title', 'order' => 'ASC'], $display->urlParams());
        $this->assertSame(
            ['posts_per_page' => 4, 'orderby' => 'title', 'order' => 'ASC'],
            $display->queryArgs()
        );
    }

    /** A chosen default still rides along: the reader asked for it. */
    public function test_choosing_the_default_per_page_is_still_a_choice(): void
    {
        $this->assertSame(['per_page' => 12], DisplayQuery::fromQueryString(['per_page' => '12'])->urlParams());
    }

    /**
     * @dataProvider junkProvider
     * @param array<string, mixed> $get
     */
    public function test_junk_falls_back_to_the_clean_url(array $get): void
    {
        $display = DisplayQuery::fromQueryString($get);

        $this->assertSame(12, $display->perPage);
        $this->assertFalse($display->isCustomised());
        $this->assertSame('https://example.org/news/', $display->carryInto('https://example.org/news/'));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function junkProvider(): array
    {
        return [
            'per_page not allowed' => [['per_page' => '7']],
            'per_page not numeric' => [['per_page' => 'abc']],
            'per_page negative'    => [['per_page' => '-4']],
            'unknown sort key'     => [['sortby' => 'rand']],
            'unknown direction'    => [['order' => 'sideways']],
            'lists, not strings'   => [['per_page' => ['4'], 'sortby' => ['date'], 'order' => ['ASC']]],
        ];
    }

    public function test_carry_into_appends_only_the_chosen_params(): void
    {
        $display = DisplayQuery::fromQueryString(['per_page' => '8', 'order' => 'desc', 'utm_source' => 'x']);

        $this->assertSame(
            'https://example.org/news/a/page/2/?per_page=8&order=DESC',
            $display->carryInto('https://example.org/news/a/page/2/')
        );
    }

    public function test_the_allowed_list_is_filterable_and_sets_the_default(): void
    {
        $filter = static fn(): array => [5, '10', 0, 10, -3];
        add_filter('sw_allowed_per_page', $filter);

        try {
            $this->assertSame([5, 10], DisplayQuery::allowedPerPage());
            // 12 isn't allowed: the last allowed value is the default.
            $this->assertSame(10, DisplayQuery::fromQueryString([])->perPage);
            $this->assertSame(5, DisplayQuery::fromQueryString(['per_page' => '5'])->perPage);
        } finally {
            remove_filter('sw_allowed_per_page', $filter);
        }
    }

    public function test_an_empty_allowed_list_falls_back_to_twelve(): void
    {
        $filter = static fn(): array => [];
        add_filter('sw_allowed_per_page', $filter);

        try {
            $this->assertSame([12], DisplayQuery::allowedPerPage());
        } finally {
            remove_filter('sw_allowed_per_page', $filter);
        }
    }

    /** REST names the sort key `orderby` and sends 0 for "the default". */
    public function test_rest_params_read_the_same_contract(): void
    {
        $request = new WP_REST_Request('GET', '/news/v1/posts');
        $request->set_param('per_page', 8);
        $request->set_param('orderby', 'modified');
        $request->set_param('order', 'desc');

        $display = DisplayQuery::fromRest($request);

        $this->assertSame(
            ['posts_per_page' => 8, 'orderby' => 'modified', 'order' => 'DESC'],
            $display->queryArgs()
        );

        $request->set_param('per_page', 0);
        $request->set_param('orderby', '');
        $request->set_param('order', '');
        $this->assertSame(['posts_per_page' => 12], DisplayQuery::fromRest($request)->queryArgs());
    }

    public function test_apply_to_sets_only_what_was_chosen(): void
    {
        $query = new WP_Query();
        DisplayQuery::fromQueryString(['per_page' => '4'])->applyTo($query);

        $this->assertSame(4, $query->get('posts_per_page'));
        $this->assertSame('', $query->get('orderby'));
        $this->assertSame('', $query->get('order'));
    }

    public function test_the_helpers_wrap_the_same_contract(): void
    {
        $_GET = ['per_page' => '8', 'sortby' => 'date'];

        try {
            $this->assertSame(8, sw_get_per_page());
            $this->assertSame(['orderby' => 'date', 'order' => null], sw_get_sort_params());
            $this->assertSame(DisplayQuery::allowedPerPage(), sw_get_allowed_per_page());
        } finally {
            $_GET = [];
        }
    }

    public function test_sources_decide_how_their_cards_render(): void
    {
        $this->assertSame(['news_category', 'search'], Source::values());

        $this->assertTrue(Source::NEWS_CATEGORY->showsExcerpt());
        $this->assertFalse(Source::NEWS_CATEGORY->showsTypeLabel());
        $this->assertSame(1, Source::NEWS_CATEGORY->cardVersion());

        $this->assertFalse(Source::SEARCH->showsExcerpt());
        $this->assertTrue(Source::SEARCH->showsTypeLabel());
        $this->assertSame(2, Source::SEARCH->cardVersion());
    }
}
