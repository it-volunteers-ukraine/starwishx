<?php

/**
 * Sort direction: WP_Query `order` values.
 *
 * File: inc/news/Enums/SortOrder.php
 */

declare(strict_types=1);

namespace News\Enums;

enum SortOrder: string
{
    case ASC  = 'ASC';
    case DESC = 'DESC';

    /** Case-insensitive; null for anything else, a list included. */
    public static function parse(mixed $raw): ?self
    {
        return is_string($raw) ? self::tryFrom(strtoupper(trim($raw))) : null;
    }
}
