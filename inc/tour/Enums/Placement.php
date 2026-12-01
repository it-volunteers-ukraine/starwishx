<?php
// File: inc/tour/Enums/Placement.php

declare(strict_types=1);

namespace Tour\Enums;

/**
 * Where a step's tooltip sits against its target.
 *
 * The values are Shepherd's `PopperPlacement` union (shepherd.js types, used
 * by TourStep in inc/tour/Assets/types.ts): change them together when
 * Shepherd's list changes. `-start` / `-end` align the tooltip to an edge.
 */
enum Placement: string
{
    case AUTO         = 'auto';
    case AUTO_START   = 'auto-start';
    case AUTO_END     = 'auto-end';
    case TOP          = 'top';
    case TOP_START    = 'top-start';
    case TOP_END      = 'top-end';
    case BOTTOM       = 'bottom';
    case BOTTOM_START = 'bottom-start';
    case BOTTOM_END   = 'bottom-end';
    case RIGHT        = 'right';
    case RIGHT_START  = 'right-start';
    case RIGHT_END    = 'right-end';
    case LEFT         = 'left';
    case LEFT_START   = 'left-start';
    case LEFT_END     = 'left-end';
}
