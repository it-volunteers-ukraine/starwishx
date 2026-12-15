<?php

/**
 * Setup for
 * Listing - Public Opportunities Discovery App
 * Version: 0.7.5
 * Author: DevFrappe
 * Email: dev.frappe@proton.me
 *
 * License: GPL v2 or later
 *
 * Include from functions.php:
 * require_once get_template_directory() . '/inc/listing/setup.php';
 */

declare(strict_types=1);

namespace Listing;

use Shared\Core\ManagedPage;

// Load helper functions first
require_once __DIR__ . '/helpers.php';

// PSR-4 for Listing\*: Listing\Core\ListingCore is Core/ListingCore.php
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, __NAMESPACE__ . '\\')) {
        return;
    }

    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen(__NAMESPACE__) + 1)) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

/**
 * The /opportunities/ page.
 *
 * The URL itself belongs to the `opportunity` post type, which declares
 * has_archive_slug "opportunities" - so WordPress routes /opportunities/ to
 * archive-opportunity.php and this page never renders. It is kept purely so
 * plugins that expect a real post object for the section have one to find,
 * which is also why it carries no template.
 */
ManagedPage::register([
    'option'        => 'sw_opportunities_page_id',
    'slug'          => 'opportunities',
    'title'         => static fn(): string => __('Opportunities', 'starwishx'),
    'legacy_option' => 'listing_page_id',
]);

// Initialize Listing
add_action('after_setup_theme', static function (): void {
    \listing();
}, 20);
