<?php

/**
 * News module — routing and archive queries.
 *
 * Owns the SEO-friendly category URL /news/{category}/, which replaces the
 * old page-hierarchy URL /news/news-by-category/{category}/.
 *
 * File: inc/news/Core/NewsCore.php
 */

declare(strict_types=1);

namespace News\Core;

use News\Api\ArchiveController;
use News\Enums\Source;
use Shared\Breadcrumbs\Trail;
use Shared\Build\AssetFile;
use WP_Query;
use WP_Term;

final class NewsCore
{
    public const string POST_TYPE = 'news';
    public const string TAXONOMY  = 'category-oportunities';
    public const string QUERY_VAR = 'news_cat';

    /** Old URL base, kept alive only to 301 away from it. */
    private const string LEGACY_BASE = 'news/news-by-category';

    /** Bump to trigger a one-shot rewrite flush after deploy. */
    private const string REWRITE_VERSION = '3';
    private const string REWRITE_OPTION  = 'sw_news_rewrites_version';

    private static ?self $instance = null;

    /** currentTerm(): false until resolved, then the term or null. */
    private WP_Term|null|false $term = false;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    /** Reset singleton (for testing only). */
    public static function reset(): void
    {
        self::$instance = null;
    }

    private function __construct()
    {
        $this->bootstrap();
    }

    private function bootstrap(): void
    {
        add_action('init',              [$this, 'registerCategoryRewrites'], 5);
        add_action('init',              [$this, 'maybeFlushRewrites'], 20);
        add_filter('query_vars',        [$this, 'registerQueryVars']);
        add_filter('request',           [$this, 'disambiguateCategoryUrl'], 20);
        add_action('pre_get_posts',     [$this, 'applyCategoryArchiveQuery']);
        add_filter('archive_template',  [$this, 'useCategoryArchiveTemplate']);
        // Priority 1: must beat the 404 template for retired URLs
        add_action('template_redirect', [$this, 'redirectLegacyCategoryUrls'], 1);

        add_action('rest_api_init',      [$this, 'registerRestRoutes']);
        add_action('wp_enqueue_scripts', [$this, 'enqueueAssets']);

        // Breadcrumbs: Home › News › {category} on /news/{category}/
        add_filter(Trail::FILTER, [$this, 'addCategoryCrumb']);

        // Canonical / title / rel prev-next for the category archive
        (new NewsSeoProvider())->register();

        // Site-wide search on WordPress's own search query
        (new SiteSearchProvider())->register();
    }

    public function registerRestRoutes(): void
    {
        (new ArchiveController())->registerRoutes();
    }

    /**
     * Load-more module — only on pages that can paginate a card list.
     */
    public function enqueueAssets(): void
    {
        if (!$this->isPaginatedContext() || !function_exists('wp_register_script_module')) {
            return;
        }

        $asset = AssetFile::read('assets/js/news-store.module.js', ['@wordpress/interactivity']);
        wp_register_script_module(
            '@starwishx/news',
            $asset['url'],
            $asset['dependencies'],
            $asset['version']
        );
        wp_enqueue_script_module('@starwishx/news');

        $this->hydrateState();
    }

    /**
     * Infrastructure state for the load-more store.
     *
     * PHP stays the single i18n authority: every string the store can render
     * is hydrated here rather than hardcoded in JS.
     */
    private function hydrateState(): void
    {
        wp_interactivity_state('news', [
            'restUrl' => rest_url('news/v1/posts'),
            'source'  => $this->currentSource()->value,
            'i18n'    => [
                'loadMore' => __('Show more', 'starwishx'),
                'loading'  => __('Loading…', 'starwishx'),
                'error'    => __('Could not load more items. Please try again.', 'starwishx'),
            ],
        ]);
    }

    /**
     * True where a paginated card list is rendered.
     *
     * /news/ is excluded on purpose: archive-news.php is a curated
     * per-category layout, not a paginated list, so there is nothing there
     * to load more of.
     */
    public function isPaginatedContext(): bool
    {
        return is_search() || self::queryVar() !== '';
    }

    /**
     * Source the REST route expects for the current page.
     */
    public function currentSource(): Source
    {
        return is_search() ? Source::SEARCH : Source::NEWS_CATEGORY;
    }

    /**
     * The category of /news/{category}/, or null anywhere else.
     *
     * One lookup for the template, the breadcrumbs and the SEO meta. Not
     * memoized before `wp`: until the main query is parsed there is nothing
     * to resolve, and caching a null then would poison every later call.
     */
    public function currentTerm(): ?WP_Term
    {
        if ($this->term !== false) {
            return $this->term;
        }

        if (!did_action('wp')) {
            return null;
        }

        $this->term = null;
        $slug       = self::queryVar();

        if ($slug === '' || is_search() || !is_post_type_archive(self::POST_TYPE)) {
            return null;
        }

        $term = get_term_by('slug', $slug, self::TAXONOMY);

        return $this->term = $term instanceof WP_Term ? $term : null;
    }

    /**
     * Breadcrumbs on /news/{category}/: the archive crumb becomes a link and
     * the category is the current page. Search scoped to news keeps its own
     * trail.
     *
     * @param  list<array{label: string, url: ?string, home?: true}> $items
     * @return list<array{label: string, url: ?string, home?: true}>
     */
    public function addCategoryCrumb(array $items): array
    {
        $term = $this->currentTerm();

        if (!$term) {
            return $items;
        }

        return Trail::appendToArchive(
            $items,
            (string) get_post_type_archive_link(self::POST_TYPE),
            $term->name
        );
    }

    /**
     * Canonical URL of a category archive.
     *
     * Derived from the post type archive link so a future change of the
     * `news` rewrite slug propagates here for free.
     */
    public function categoryUrl(string $slug): string
    {
        $base = get_post_type_archive_link(self::POST_TYPE) ?: home_url('/' . self::POST_TYPE . '/');

        return user_trailingslashit(trailingslashit($base) . $slug);
    }

    /**
     * Rewrite rules for /news/{category}/.
     *
     * The negative lookahead keeps WordPress's own archive URLs working —
     * /news/page/N/ pagination and the feed (/news/feed/, /news/rss2/…) —
     * otherwise `page` or `feed` would be read as a category. The post type's
     * feed rules aren't always ahead of these: SCF re-adds them at the end
     * when it saves the post type.
     */
    public function registerCategoryRewrites(): void
    {
        global $wp_rewrite;
        $reserved = implode('|', [$wp_rewrite->pagination_base, ...$wp_rewrite->feeds]);
        $slug     = '(?!(?:' . $reserved . ')(?:/|$))([^/]+)';

        add_rewrite_rule(
            self::POST_TYPE . '/' . $slug . '/?$',
            'index.php?post_type=' . self::POST_TYPE . '&' . self::QUERY_VAR . '=$matches[1]',
            'top'
        );
        add_rewrite_rule(
            self::POST_TYPE . '/' . $slug . '/page/([0-9]+)/?$',
            'index.php?post_type=' . self::POST_TYPE . '&' . self::QUERY_VAR . '=$matches[1]&paged=$matches[2]',
            'top'
        );
    }

    /**
     * Flush rewrites once per REWRITE_VERSION.
     *
     * Without this the new URLs 404 until someone opens Settings →
     * Permalinks, which is a poor first-run experience for contributors.
     * Autoloaded: it is read on every request, and a non-autoloaded option
     * costs a query of its own each time.
     */
    public function maybeFlushRewrites(): void
    {
        if (get_option(self::REWRITE_OPTION) === self::REWRITE_VERSION) {
            return;
        }

        flush_rewrite_rules(false);
        update_option(self::REWRITE_OPTION, self::REWRITE_VERSION, true);
    }

    public function registerQueryVars(array $vars): array
    {
        $vars[] = self::QUERY_VAR;

        return $vars;
    }

    /**
     * Tell category archives apart from single posts.
     *
     * /news/{segment}/ matches both a category slug and a post slug — the
     * `news` CPT publishes its singles under the same base. When the segment
     * is not a real term, hand the request back to WordPress as a single post.
     */
    public function disambiguateCategoryUrl(array $vars): array
    {
        $slug = $vars[self::QUERY_VAR] ?? null;

        if (!is_string($slug) || $slug === '') {
            return $vars;
        }

        if (get_term_by('slug', $slug, self::TAXONOMY) instanceof WP_Term) {
            return $vars;
        }

        // Not a term — resolve as a single news post instead.
        // post_type=news is already set by the rewrite rule; adding `name`
        // switches WordPress from archive to single-post mode.
        $vars['name'] = $slug;
        unset($vars[self::QUERY_VAR]);

        return $vars;
    }

    /**
     * Constrain the main query on /news/{category}/.
     *
     * news_cat is a custom query var, so the taxonomy filter has to be
     * applied here — and applying it to the main query is what gives the
     * template free, correct pagination via max_num_pages.
     */
    public function applyCategoryArchiveQuery(WP_Query $query): void
    {
        if (is_admin() || !$query->is_main_query()) {
            return;
        }

        $slug = $query->get(self::QUERY_VAR);

        if (!is_string($slug) || $slug === '') {
            return;
        }

        $query->set('post_type',   self::POST_TYPE);
        $query->set('post_status', 'publish');
        $query->set('tax_query', [[
            'taxonomy' => self::TAXONOMY,
            'field'    => 'slug',
            'terms'    => $slug,
        ]]);

        DisplayQuery::fromQueryString($_GET)->applyTo($query);
    }

    /**
     * /news/ keeps archive-news.php; /news/{category}/ gets its own template.
     */
    public function useCategoryArchiveTemplate(string $template): string
    {
        if (self::queryVar() === '') {
            return $template;
        }

        return locate_template('templates/archive-news-category.php') ?: $template;
    }

    /**
     * 301 the retired /news/news-by-category/… URLs.
     *
     * Matched on the request path rather than a query var: the rewrite rule
     * that used to produce those URLs is gone, so nothing parses them any more.
     */
    public function redirectLegacyCategoryUrls(): void
    {
        $path = trim(self::requestPath(), '/');

        if ($path !== self::LEGACY_BASE && !str_starts_with($path, self::LEGACY_BASE . '/')) {
            return;
        }

        $slug = sanitize_title(explode('/', $path)[2] ?? '');

        $target = $slug !== ''
            ? $this->categoryUrl($slug)
            : (get_post_type_archive_link(self::POST_TYPE) ?: home_url('/'));

        wp_safe_redirect($target, 301);
        exit;
    }

    /**
     * Path of the current request (no query string), '' when there is none.
     */
    public static function requestPath(): string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '';

        return is_string($uri) ? (string) (wp_parse_url($uri, PHP_URL_PATH) ?? '') : '';
    }

    /** The news_cat query var; '' when absent or not a string. */
    private static function queryVar(): string
    {
        $slug = get_query_var(self::QUERY_VAR);

        return is_string($slug) ? $slug : '';
    }
}
