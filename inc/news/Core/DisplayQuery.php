<?php

/**
 * How a news archive or search shows its results: items per page and sort.
 *
 * The one display contract, read the same way on a page load (the query
 * string: `per_page`, `sortby`, `order`) and in the REST route behind
 * "Show more" (`per_page`, `orderby`, `order`), so a page of results, its
 * pagination, its canonical and the next page loaded in place can never
 * disagree. Unknown values fall back to the defaults.
 *
 * Immutable; build it with fromQueryString() or fromRest().
 *
 * File: inc/news/Core/DisplayQuery.php
 */

declare(strict_types=1);

namespace News\Core;

use News\Enums\OrderBy;
use News\Enums\SortOrder;
use WP_Query;
use WP_REST_Request;

final readonly class DisplayQuery
{
    /** The per_page used when the allowed list has it and none was chosen. */
    public const int PREFERRED_PER_PAGE = 12;

    /**
     * @param bool $perPageChosen The reader asked for this per_page (a valid
     *                            value): it rides along in URLs.
     */
    private function __construct(
        public int $perPage,
        public bool $perPageChosen,
        public ?OrderBy $orderBy,
        public ?SortOrder $order,
    ) {}

    /** @param array<string, mixed> $get $_GET-shaped: slashed, keys as sent. */
    public static function fromQueryString(array $get): self
    {
        return self::create($get['per_page'] ?? null, $get['sortby'] ?? null, $get['order'] ?? null);
    }

    /** news/v1/posts: `per_page` 0 means the default. */
    public static function fromRest(WP_REST_Request $request): self
    {
        return self::create(
            $request->get_param('per_page'),
            $request->get_param('orderby'),
            $request->get_param('order'),
        );
    }

    /**
     * Allowed posts_per_page values, filterable through `sw_allowed_per_page`.
     *
     * @return list<int>
     */
    public static function allowedPerPage(): array
    {
        $allowed = (array) apply_filters('sw_allowed_per_page', [4, 8, 12]);
        $allowed = array_values(array_unique(array_filter(array_map(intval(...), $allowed), static fn(int $n): bool => $n > 0)));

        return $allowed ?: [self::PREFERRED_PER_PAGE];
    }

    private static function create(mixed $perPage, mixed $orderBy, mixed $order): self
    {
        $allowed   = self::allowedPerPage();
        $requested = is_numeric($perPage) ? (int) $perPage : 0;
        $chosen    = in_array($requested, $allowed, true);

        return new self(
            $chosen ? $requested : self::defaultPerPage($allowed),
            $chosen,
            OrderBy::parse($orderBy),
            SortOrder::parse($order),
        );
    }

    /** @param non-empty-list<int> $allowed */
    private static function defaultPerPage(array $allowed): int
    {
        return in_array(self::PREFERRED_PER_PAGE, $allowed, true)
            ? self::PREFERRED_PER_PAGE
            : array_last($allowed);
    }

    /**
     * The WP_Query args this contract sets. orderby/order only when chosen,
     * so WP_Query's own defaults (date DESC; relevance on search) stay.
     *
     * @return array{posts_per_page: int, orderby?: string, order?: string}
     */
    public function queryArgs(): array
    {
        return array_filter([
            'posts_per_page' => $this->perPage,
            'orderby'        => $this->orderBy?->value,
            'order'          => $this->order?->value,
        ], static fn(mixed $value): bool => $value !== null);
    }

    public function applyTo(WP_Query $query): void
    {
        foreach ($this->queryArgs() as $key => $value) {
            $query->set($key, $value);
        }
    }

    /**
     * What the reader chose, as query-string params: carried across page
     * links and redirects, and what makes a URL a display variant. A default
     * nobody asked for stays out of the URL.
     *
     * @return array{per_page?: int, sortby?: string, order?: string}
     */
    public function urlParams(): array
    {
        return array_filter([
            'per_page' => $this->perPageChosen ? $this->perPage : null,
            'sortby'   => $this->orderBy?->value,
            'order'    => $this->order?->value,
        ], static fn(mixed $value): bool => $value !== null);
    }

    /** Is this a display variant of the plain URL? */
    public function isCustomised(): bool
    {
        return $this->urlParams() !== [];
    }

    public function carryInto(string $url): string
    {
        $params = $this->urlParams();

        return $params ? add_query_arg($params, $url) : $url;
    }
}
