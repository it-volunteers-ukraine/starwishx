<?php

/**
 * What a card list is drawn from: the `source` of news/v1/posts and the
 * `source` the load-more store is hydrated with.
 *
 * The REST param is `source`, not `context`: `context` is reserved by the
 * REST API (view/edit/embed).
 *
 * File: inc/news/Enums/Source.php
 */

declare(strict_types=1);

namespace News\Enums;

enum Source: string
{
    /** /news/{category}/ */
    case NEWS_CATEGORY = 'news_category';
    /** /search/{term}/: news, opportunities and projects together. */
    case SEARCH = 'search';

    /** @return list<string> The wire values, for a REST `enum`. */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Category cards carry their excerpt; search results don't. */
    public function showsExcerpt(): bool
    {
        return $this === self::NEWS_CATEGORY;
    }

    /** Search mixes post types, so each card names its own. */
    public function showsTypeLabel(): bool
    {
        return $this === self::SEARCH;
    }

    /** news-card.php's visual variant (`card-version-{n}`). */
    public function cardVersion(): int
    {
        return match ($this) {
            self::NEWS_CATEGORY => 1,
            self::SEARCH        => 2,
        };
    }
}
