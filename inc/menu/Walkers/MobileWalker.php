<?php

/**
 * Mobile header menu (the burger menu): the top level, and below it the
 * submenus the editor chose to show as a grid of tiles, always open.
 *
 * Items with the CSS class "hide-mobile" are left out, with their submenus.
 *
 * Two levels: header.php passes 'depth' => 2.
 *
 * File: inc/menu/Walkers/MobileWalker.php
 */

declare(strict_types=1);

namespace Menu\Walkers;

final class MobileWalker extends HeaderWalker
{
    private const string HIDDEN_CLASS = 'hide-mobile';

    /** The "Submenu type in the mobile version" field (MenuCore). */
    private const string GRID = 'custom_grid';

    /**
     * Leaves out hidden items, and submenus that aren't shown. From here on
     * $this->has_children means "has a grid below it".
     */
    #[\Override]
    public function display_element($element, &$children_elements, $max_depth, $depth, $args, &$output): void
    {
        if (in_array(self::HIDDEN_CLASS, (array) $element->classes, true)) {
            return;
        }

        if (get_post_meta($element->ID, 'mobile_submenu_type', true) !== self::GRID) {
            unset($children_elements[$element->ID]);
        }

        parent::display_element($element, $children_elements, $max_depth, $depth, $args, $output);
    }

    #[\Override]
    public function start_lvl(&$output, $depth = 0, $args = null): void
    {
        $output .= '<ul class="mobile-submenu">';
    }

    #[\Override]
    public function start_el(&$output, $data_object, $depth = 0, $args = null, $current_object_id = 0): void
    {
        if ($depth > 0) {
            $output .= $this->openItem($data_object, $depth, $args)
                . $this->openLink($data_object, 'mobile-submenu-item')
                . $this->tile($data_object)
                . '</a>';

            return;
        }

        $output .= $this->openItem($data_object, $depth, $args, $this->has_children ? 'menu-item-custom-grid' : '')
            . $this->openLink($data_object, 'menu-button')
            . '<span>' . esc_html($data_object->title) . '</span>';

        if ($this->has_children) {
            // An image, not the sprite: its gradient doesn't work through <use>.
            $output .= '<img class="icon-menu-custom" width="24" height="24" alt="" src="'
                . esc_url(get_template_directory_uri() . '/assets/img/icon-stars-gradient.svg') . '">';
        }

        $output .= '</a>';
    }
}
