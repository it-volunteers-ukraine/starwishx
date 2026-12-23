<?php

/**
 * Reusable collapsible tag list with Interactivity API toggle.
 *
 * Renders a "Show N more / Show less" toggle powered by data-wp-context.
 * Each instance is self-contained (own data-wp-interactive="shared" wrapper).
 *
 * Consumer stores must import collapsible-store.ts to register the "shared" namespace:
 *   import "../../shared/Assets/collapsible-store.ts";
 *
 * File: inc/shared/View/CollapsibleList.php
 */

declare(strict_types=1);

namespace Shared\View;

final class CollapsibleList
{
    private static int $counter = 0;

    /**
     * Render a tag list with iAPI-powered "Show N more / Show less".
     *
     * @param array  $items        WP_Term objects, arrays with 'name' key, or strings.
     * @param string $itemClass    CSS class per <li> (e.g. 'tag-beneficiaries').
     * @param int    $visibleCount Items visible before collapse.
     * @param array  $options      Optional overrides:
     *                             - containerClass (string, default 'tag-list')
     *                             - addTermSlug    (bool,   default false)
     */
    public static function render(
        array  $items,
        string $itemClass,
        int    $visibleCount = 3,
        array  $options = []
    ): string {
        $containerClass = $options['containerClass'] ?? 'tag-list';
        $addTermSlug    = (bool) ($options['addTermSlug'] ?? false);

        $validItems = array_values(array_filter(
            $items,
            static fn(mixed $item): bool => self::itemName($item) !== ''
        ));

        if (empty($validItems)) {
            return '';
        }

        $total = count($validItems);

        // No collapse needed — plain list, no iAPI wrapper.
        if ($total <= $visibleCount || $visibleCount <= 0) {
            return sprintf(
                '<ul class="%s">%s</ul>',
                esc_attr($containerClass),
                self::renderItems($validItems, $itemClass, $addTermSlug)
            );
        }

        $visible   = array_slice($validItems, 0, $visibleCount);
        $hidden    = array_slice($validItems, $visibleCount);
        $remaining = count($hidden);
        $uid       = 'collapsible-' . (++self::$counter);

        $labelMore = $remaining === 1
            ? __('Show 1 more', 'starwishx')
            : sprintf(
                /* translators: %d: number of hidden items */
                _n('Show %d more', 'Show %d more', $remaining, 'starwishx'),
                $remaining
            );
        $labelLess = __('Show less', 'starwishx');

        // JSON_HEX_TAG  — escapes < > (prevents script injection)
        // JSON_HEX_AMP  — escapes &   (prevents entity ambiguity)
        // JSON_HEX_APOS — escapes '   (safe inside single-quoted HTML attribute)
        $context = wp_json_encode([
            'isExpanded' => false,
            'labelMore'  => $labelMore,
            'labelLess'  => $labelLess,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);

        // One <ul>: it is one list, so a screen reader announces its real size
        // ("list, 8 items") instead of two lists. The overflow items are
        // hidden <li>s; `hidden` and aria-expanded="false" are written into
        // the HTML so the collapsed state holds before the store hydrates
        // (single-opportunity.php is not run through
        // wp_interactivity_process_directives()).
        return sprintf(
            '<div data-wp-interactive="shared" data-wp-context=\'%1$s\'>'
                . '<ul id="%4$s" class="%2$s">%3$s%6$s</ul>'
                . '<button type="button" class="collapsible__toggle btn-tertiary"'
                . ' data-wp-on--click="actions.toggleCollapsible"'
                . ' aria-expanded="false"'
                . ' data-wp-bind--aria-expanded="state.isCollapsibleExpanded"'
                . ' aria-controls="%4$s">'
                . '<span data-wp-text="state.collapsibleToggleLabel">%5$s</span>'
                . '</button>'
                . '</div>',
            $context,  // 1 — raw JSON (safe via JSON_HEX_* flags, NOT esc_attr)
            esc_attr($containerClass), // 2
            self::renderItems($visible, $itemClass, $addTermSlug),        // 3
            esc_attr($uid),            // 4
            esc_html($labelMore),      // 5 — SSR fallback text
            self::renderItems($hidden, $itemClass, $addTermSlug, true)    // 6
        );
    }

    private static function itemName(mixed $item): string
    {
        $name = match (true) {
            is_object($item) => $item->name ?? '',
            is_array($item)  => $item['name'] ?? '',
            default          => $item,
        };

        return is_scalar($name) ? trim((string) $name) : '';
    }

    private static function renderItems(
        array $items,
        string $itemClass,
        bool $addTermSlug,
        bool $collapsed = false
    ): string {
        $hidden = $collapsed ? ' hidden data-wp-bind--hidden="!state.isCollapsibleExpanded"' : '';

        return implode('', array_map(static function (mixed $item) use ($itemClass, $addTermSlug, $hidden): string {
            $slugClass = ($addTermSlug && is_object($item) && !empty($item->slug))
                ? ' ' . $item->slug
                : '';

            return sprintf(
                '<li class="%s"%s>%s</li>',
                esc_attr($itemClass . $slugClass),
                $hidden,
                esc_html(self::itemName($item))
            );
        }, $items));
    }
}
