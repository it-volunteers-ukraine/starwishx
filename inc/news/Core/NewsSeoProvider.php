<?php

/**
 * SEO meta for the news category archive.
 *
 * /news/{category}/ is a post type archive as far as WordPress — and Rank
 * Math — are concerned, so without this every category page canonicalises to
 * /news/ and advertises /news/page/2/ as its next page. That would hide the
 * new URLs from search engines, which is the whole point of introducing them.
 *
 * Mirrors inc/listing/Core/ListingSeoProvider.php, minus the facet handling
 * the Listing archive needs.
 *
 * File: inc/news/Core/NewsSeoProvider.php
 */

declare(strict_types=1);

namespace News\Core;

use WP_Term;

final class NewsSeoProvider
{
    /**
     * Rank Math filters are attached immediately, not at template_redirect:
     * it builds its canonical from Paper, which is generated earlier than
     * template_redirect, so a late-attached filter never runs.
     * Each callback checks the context itself.
     */
    public function register(): void
    {
        // Display-parameter URLs are the same posts in a different slice or
        // order. Applies to every archive here, not just category pages.
        add_filter('rank_math/frontend/robots', [$this, 'filterRobots']);
        add_filter('wp_robots',                 [$this, 'filterCoreRobots']);

        if (defined('RANK_MATH_VERSION')) {
            add_filter('rank_math/frontend/title',       [$this, 'filterRankMathTitle']);
            add_filter('rank_math/frontend/description', [$this, 'getDescription']);
            add_filter('rank_math/frontend/canonical',   [$this, 'getCanonical']);
            // Rank Math derives rel prev/next from its *unpaged* canonical,
            // which is computed before the canonical filter runs — its links
            // would still point at /news/page/N/. Emit our own instead.
            add_filter('rank_math/frontend/disable_adjacent_rel_links', [$this, 'maybeDisableAdjacentLinks']);
            add_action('wp_head', [$this, 'renderAdjacentLinks'], 22);

            return;
        }

        add_action('template_redirect', [$this, 'initFallback']);
    }

    /**
     * No SEO plugin — the theme owns title, description, OG and canonical.
     */
    public function initFallback(): void
    {
        if (!$this->term()) {
            return;
        }

        add_filter('document_title_parts', [$this, 'filterTitleParts']);
        remove_action('wp_head', 'rel_canonical');
        add_action('wp_head', [$this, 'renderMeta'], 1);
    }

    public function maybeDisableAdjacentLinks(bool $disable): bool
    {
        return $this->term() ? true : $disable;
    }

    /** Current category term, or null when this is not the category archive. */
    private function term(): ?WP_Term
    {
        return NewsCore::instance()->currentTerm();
    }

    // ── Title ────────────────────────────────────────────────────────

    public function filterTitleParts(array $parts): array
    {
        $parts['title'] = $this->buildTitle();

        return $parts;
    }

    /**
     * Rank Math computes its own title; keep its " SEP Site Name" suffix.
     */
    public function filterRankMathTitle(string $title): string
    {
        if (!$this->term()) {
            return $title;
        }

        $custom = $this->buildTitle();

        foreach ([' - ', ' | ', ' — ', ' – '] as $sep) {
            $pos = mb_strrpos($title, $sep);

            if ($pos !== false) {
                return $custom . mb_substr($title, $pos);
            }
        }

        return $custom;
    }

    // ── Description ──────────────────────────────────────────────────

    public function getDescription(string $description = ''): string
    {
        $term = $this->term();

        if (!$term) {
            return $description;
        }

        if ($term->description) {
            return wp_trim_words(wp_strip_all_tags($term->description), 30, '…');
        }

        return get_post_type_object(NewsCore::POST_TYPE)?->description ?: $description;
    }

    // ── Canonical ────────────────────────────────────────────────────

    public function getCanonical(string $canonical = ''): string
    {
        // A per_page or sort variant is not the same content as the clean URL —
        // page 2 of 8-per-page holds different posts than page 2 of 12. Pointing
        // one at the other would be a false canonical, and pairing a cross
        // canonical with noindex is the combination Google warns about. These
        // URLs canonicalise to themselves and rely on noindex instead.
        // Only on the archives this provider owns: elsewhere a stray ?order=
        // is none of its business.
        if ($this->isParameterisedArchive()) {
            return $this->display()->carryInto(home_url(NewsCore::requestPath()));
        }

        if (!$this->term()) {
            return $canonical;
        }

        return $this->categoryUrl($this->currentPage());
    }

    // ── Robots ───────────────────────────────────────────────────────

    /**
     * noindex, follow for display-parameter URLs.
     *
     * `follow` on purpose: the posts linked from these pages should still be
     * crawled, it is only the slice-and-sort permutations that should not
     * compete with the clean archive.
     *
     * @param array $robots Directive map, e.g. ['index' => 'index'].
     */
    public function filterRobots(array $robots): array
    {
        if (!$this->isParameterisedArchive()) {
            return $robots;
        }

        $robots['index']  = 'noindex';
        $robots['follow'] = 'follow';

        return $robots;
    }

    /**
     * Same directive through core's wp_robots, for when Rank Math is inactive.
     */
    public function filterCoreRobots(array $robots): array
    {
        if (!$this->isParameterisedArchive()) {
            return $robots;
        }

        $robots['noindex'] = true;
        $robots['follow']  = true;

        return $robots;
    }

    /**
     * A news archive or search shown with display params that change it. A
     * param with an unknown value changes nothing, so the URL is the clean
     * one in disguise: indexable, with the clean canonical.
     */
    private function isParameterisedArchive(): bool
    {
        if (!did_action('wp')) {
            return false;
        }

        if (!is_post_type_archive(NewsCore::POST_TYPE) && !is_search()) {
            return false;
        }

        return $this->display()->isCustomised();
    }

    private function display(): DisplayQuery
    {
        return DisplayQuery::fromQueryString($_GET);
    }

    // ── Renderers ────────────────────────────────────────────────────

    /**
     * rel prev/next keep the display params: page 2 of a 4-per-page list is
     * not page 2 of the default one.
     */
    public function renderAdjacentLinks(): void
    {
        if (!$this->term()) {
            return;
        }

        $page    = $this->currentPage();
        $total   = (int) ($GLOBALS['wp_query']->max_num_pages ?? 1);
        $display = $this->display();

        if ($page > 1) {
            printf('<link rel="prev" href="%s">' . "\n", esc_url($display->carryInto($this->categoryUrl($page - 1))));
        }

        if ($page < $total) {
            printf('<link rel="next" href="%s">' . "\n", esc_url($display->carryInto($this->categoryUrl($page + 1))));
        }
    }

    /**
     * Full meta output when no SEO plugin is active.
     */
    public function renderMeta(): void
    {
        $description = $this->getDescription();
        $canonical   = $this->getCanonical();
        $title       = $this->buildTitle();

        if ($description) {
            printf('<meta name="description" content="%s">' . "\n", esc_attr($description));
        }

        echo '<meta property="og:type" content="website">' . "\n";
        printf('<meta property="og:title" content="%s">' . "\n", esc_attr($title));

        if ($description) {
            printf('<meta property="og:description" content="%s">' . "\n", esc_attr($description));
        }

        printf('<meta property="og:url" content="%s">' . "\n", esc_url($canonical));
        printf('<meta property="og:site_name" content="%s">' . "\n", esc_attr(get_bloginfo('name')));
        printf('<link rel="canonical" href="%s">' . "\n", esc_url($canonical));

        $this->renderAdjacentLinks();
    }

    // ── Internals ────────────────────────────────────────────────────

    private function buildTitle(): string
    {
        return sprintf(
            '%s — %s',
            $this->term()?->name ?? '',
            get_post_type_object(NewsCore::POST_TYPE)?->labels->name ?? __('News', 'starwishx')
        );
    }

    private function currentPage(): int
    {
        return max(1, (int) get_query_var('paged'));
    }

    private function categoryUrl(int $page = 1): string
    {
        $term = $this->term();

        if (!$term) {
            return '';
        }

        $url = NewsCore::instance()->categoryUrl($term->slug);

        if ($page > 1) {
            global $wp_rewrite;
            $base = $wp_rewrite->pagination_base ?: 'page';
            $url  = user_trailingslashit(trailingslashit($url) . $base . '/' . $page);
        }

        return $url;
    }
}
