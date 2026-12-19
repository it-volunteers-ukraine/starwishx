<?php

/**
 * Social Share module — global helper
 *
 * File: inc/social-share/helpers.php
 */

declare(strict_types=1);

function social_share(): \SocialShare\Core\SocialShareCore
{
    return \SocialShare\Core\SocialShareCore::instance();
}
