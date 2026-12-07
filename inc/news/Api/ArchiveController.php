<?php

/**
 * REST route behind the "Load more" button.
 *
 * Replaces the admin-ajax `load_news` action, which took `post_type` from the
 * query string and handed it straight to WP_Query. Here the caller names a
 * *source* from a fixed list and the post types are derived server-side.
 *
 * The param is `source`, not `context`: `context` is reserved by the REST API
 * (view/edit/embed), and a route-level enum on that name is not enforced —
 * an unknown value slipped through to an unconstrained query.
 *
 * Search shares this route: its results are the same cards under the same
 * pagination contract.
 *
 * File: inc/news/Api/ArchiveController.php
 */

declare(strict_types=1);

namespace News\Api;

use News\Core\DisplayQuery;
use News\Core\NewsCore;
use News\Enums\OrderBy;
use News\Enums\Source;
use Shared\Core\AbstractApiController;
use WP_Query;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

final class ArchiveController extends AbstractApiController
{
    protected $namespace = 'news/v1';

    #[\Override]
    public function registerRoutes(): void
    {
        register_rest_route($this->namespace, '/posts', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'getPosts'],
                'permission_callback' => '__return_true', // public archive data
                'args'                => $this->getCollectionArgs(),
            ],
        ]);
    }

    private function getCollectionArgs(): array
    {
        return [
            'source' => [
                'required'          => true,
                'type'              => 'string',
                'enum'              => Source::values(),
                'sanitize_callback' => 'sanitize_key',
            ],
            'slug' => [
                'type'              => 'string',
                'default'           => '',
                'sanitize_callback' => 'sanitize_title',
            ],
            's' => [
                'type'              => 'string',
                'default'           => '',
                'sanitize_callback' => 'sanitize_text_field',
            ],
            'page' => [
                'type'              => 'integer',
                'default'           => 1,
                'sanitize_callback' => 'absint',
            ],
            'per_page' => [
                'type'              => 'integer',
                'default'           => 0, // 0 = site default
                'sanitize_callback' => 'absint',
            ],
            'orderby' => [
                'type'              => 'string',
                'default'           => '',
                'enum'              => ['', ...OrderBy::values()],
                'sanitize_callback' => 'sanitize_key',
            ],
            'order' => [
                'type'              => 'string',
                'default'           => '',
                'enum'              => ['', 'ASC', 'DESC', 'asc', 'desc'],
                'sanitize_callback' => 'sanitize_text_field',
            ],
        ];
    }

    public function getPosts(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        // The route's enum has already rejected anything else; the guard
        // stays because the query must never run without a post_type.
        $source = Source::tryFrom((string) $request->get_param('source'));

        if ($source === null) {
            return $this->error(__('Unknown source.', 'starwishx'), 400, 'invalid_source');
        }

        $args = $this->buildQueryArgs($request, $source);

        if (is_wp_error($args)) {
            return $args;
        }

        $query = new WP_Query($args);

        update_post_thumbnail_cache($query);

        return $this->success([
            'html'      => $this->renderCards($query, $source),
            'page'      => (int) $args['paged'],
            'max_pages' => (int) $query->max_num_pages,
            'found'     => (int) $query->found_posts,
        ]);
    }

    /**
     * The page's WP_Query args: the shared display contract (DisplayQuery,
     * as on the page that asked) plus what the source restricts to.
     */
    private function buildQueryArgs(WP_REST_Request $request, Source $source): array|WP_Error
    {
        $restriction = match ($source) {
            Source::NEWS_CATEGORY => $this->categoryRestriction((string) $request->get_param('slug')),
            Source::SEARCH        => $this->searchRestriction((string) $request->get_param('s')),
        };

        if (is_wp_error($restriction)) {
            return $restriction;
        }

        return [
            'post_status'   => 'publish',
            'paged'         => max(1, (int) $request->get_param('page')),
            'no_found_rows' => false,
            ...DisplayQuery::fromRest($request)->queryArgs(),
            ...$restriction,
        ];
    }

    /** @return array<string, mixed>|WP_Error */
    private function categoryRestriction(string $slug): array|WP_Error
    {
        $term = $slug !== '' ? get_term_by('slug', $slug, NewsCore::TAXONOMY) : null;

        if (!$term instanceof \WP_Term) {
            return $this->error(__('Unknown category.', 'starwishx'), 404, 'invalid_category');
        }

        return [
            'post_type' => NewsCore::POST_TYPE,
            'tax_query' => [[
                'taxonomy' => NewsCore::TAXONOMY,
                'field'    => 'slug',
                'terms'    => $term->slug,
            ]],
        ];
    }

    /** @return array<string, mixed>|WP_Error */
    private function searchRestriction(string $search): array|WP_Error
    {
        if ($search === '') {
            return $this->error(__('A search term is required.', 'starwishx'), 400, 'missing_search_term');
        }

        return [
            'post_type' => sw_searchable_post_types(),
            's'         => $search,
        ];
    }

    /**
     * Render the same template part the server-side pages use, so appended
     * cards are byte-identical to the ones already on screen.
     */
    private function renderCards(WP_Query $query, Source $source): string
    {
        sw_attach_card_terms($query->posts, NewsCore::TAXONOMY);

        ob_start();

        foreach ($query->posts as $post_item) {
            get_template_part('template-parts/news-card', null, [
                'post'            => $post_item,
                'show_excerpt'    => $source->showsExcerpt(),
                'post_type_label' => $source->showsTypeLabel()
                    ? (get_post_type_object($post_item->post_type)?->labels->singular_name ?? '')
                    : '',
                'card_version'    => $source->cardVersion(),
            ]);
        }

        return (string) ob_get_clean();
    }
}
