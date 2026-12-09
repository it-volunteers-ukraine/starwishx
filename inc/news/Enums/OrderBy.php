<?php

/**
 * The sort keys a news archive or search accepts: WP_Query `orderby` values.
 *
 * File: inc/news/Enums/OrderBy.php
 */

declare(strict_types=1);

namespace News\Enums;

enum OrderBy: string
{
    case DATE      = 'date';
    case TITLE     = 'title';
    case MODIFIED  = 'modified';
    /** Meaningful on search only; WP_Query ignores it elsewhere. */
    case RELEVANCE = 'relevance';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Case-insensitive; null for anything else, a list included. */
    public static function parse(mixed $raw): ?self
    {
        return is_string($raw) ? self::tryFrom(strtolower(trim($raw))) : null;
    }
}
