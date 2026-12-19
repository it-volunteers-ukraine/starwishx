<?php

/**
 * Desktop header menu: the top level, and submenus of picture tiles that open
 * on hover and keyboard focus (src/scss/components/header/_menu.scss).
 *
 * Two levels: header.php passes 'depth' => 2.
 *
 * File: inc/menu/Walkers/DesktopWalker.php
 */

declare(strict_types=1);

namespace Menu\Walkers;

final class DesktopWalker extends HeaderWalker
{
    #[\Override]
    public function start_lvl(&$output, $depth = 0, $args = null): void
    {
        $output .= '<ul class="sub-menu">';
    }

    #[\Override]
    public function start_el(&$output, $data_object, $depth = 0, $args = null, $current_object_id = 0): void
    {
        $output .= $this->openItem($data_object, $depth, $args)
            . $this->openLink($data_object, 'submenu-link');

        if ($depth > 0) {
            $output .= $this->tile($data_object);
        } else {
            $output .= '<span class="submenu-text">' . esc_html($data_object->title) . '</span>';
            if ($this->has_children) {
                $output .= sw_svg('icon-arrows', 24, class: 'arrow-icon');
            }
        }

        $output .= '</a>';
    }
}
