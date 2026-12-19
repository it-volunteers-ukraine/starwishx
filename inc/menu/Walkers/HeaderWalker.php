<?php

/**
 * What the header's two menus share: the <li>, the link's attributes, and the
 * submenu's picture tile.
 *
 * Fields of a menu item (Appearance → Menus), read as plain post meta:
 * - images              the tile's picture, an attachment id
 * - menu_auth_gate      guests get the login popup instead of the page
 * - mobile_submenu_type 'custom_grid' shows the submenu on mobile (MobileWalker)
 *
 * File: inc/menu/Walkers/HeaderWalker.php
 */

declare(strict_types=1);

namespace Menu\Walkers;

abstract class HeaderWalker extends \Walker_Nav_Menu
{
    /**
     * Loads the tiles' pictures together: two queries for all of them, not
     * two for each. The second menu on the page finds them in the cache.
     */
    #[\Override]
    public function walk($elements, $max_depth, ...$args): string
    {
        $imageIds = array_map(self::imageId(...), $elements)
            |> array_filter(...)
            |> array_unique(...);

        _prime_post_caches($imageIds, false);

        return parent::walk($elements, $max_depth, ...$args);
    }

    #[\Override]
    public function end_lvl(&$output, $depth = 0, $args = null): void
    {
        $output .= '</ul>';
    }

    #[\Override]
    public function end_el(&$output, $data_object, $depth = 0, $args = null): void
    {
        $output .= '</li>';
    }

    /**
     * The opening <li>, with the classes WordPress and the editor gave it.
     * Not the id that core adds: both menus hold the same items.
     */
    protected function openItem(object $item, int $depth, ?object $args, string ...$extra): string
    {
        $classes = apply_filters(
            'nav_menu_css_class',
            array_filter([...(array) $item->classes, ...$extra]),
            $item,
            $args,
            $depth
        );

        return '<li' . $this->build_atts(['class' => implode(' ', $classes)]) . '>';
    }

    /** The opening <a>. Guests get the login popup on a gated link. */
    protected function openLink(object $item, string $class): string
    {
        $attributes = [
            'class'        => $class,
            'href'         => $item->url,
            'target'       => $item->target,
            'rel'          => $item->xfn,
            'aria-current' => $item->current ? 'page' : '',
        ];

        if (!is_user_logged_in() && get_post_meta($item->ID, 'menu_auth_gate', true)) {
            $attributes['aria-haspopup']     = 'dialog';
            $attributes['data-wp-on--click'] = 'actions.handleAuthGate';
        }

        // Escapes the values and leaves out the empty ones.
        return '<a' . $this->build_atts($attributes) . '>';
    }

    /**
     * A submenu item's content: the picture with its caption, or only the
     * text. The picture's alt is empty, as the caption already names the link.
     */
    protected function tile(object $item): string
    {
        $title   = esc_html($item->title);
        $imageId = self::imageId($item);
        $image   = $imageId === 0 ? '' : wp_get_attachment_image($imageId, 'medium_large', false, [
            'class'   => 'submenu-bg-image',
            'loading' => 'lazy',
            'alt'     => '',
        ]);

        if ($image === '') {
            return '<span class="submenu-text">' . $title . '</span>';
        }

        return '<figure class="submenu-figure">' . $image
            . '<figcaption class="submenu-text">' . $title . '</figcaption></figure>';
    }

    private static function imageId(object $item): int
    {
        return (int) get_post_meta($item->ID, 'images', true);
    }
}
