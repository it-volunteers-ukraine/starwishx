<?php

/**
 * Chat module — global helper
 *
 * File: inc/chat/helpers.php
 */

declare(strict_types=1);

function chat(): \Chat\Core\ChatCore
{
    return \Chat\Core\ChatCore::instance();
}
