<?php

/**
 * The header's two menus (inc/menu/Walkers, header.php): what each shows of
 * the same menu, where the links go, who gets the login popup, and how many
 * queries the pictures cost. Also that the module leaves wp_kses() alone.
 *
 * File: tests/php/Menu/MenuWalkersTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Menu;

use Dom\HTMLDocument;
use Menu\Walkers\DesktopWalker;
use Menu\Walkers\HeaderWalker;
use Menu\Walkers\MobileWalker;
use Starwishx\Tests\Support\ChecksMarkup;
use WP_UnitTestCase;

final class MenuWalkersTest extends WP_UnitTestCase
{
    use ChecksMarkup;

    private const string GATE = 'actions.handleAuthGate';

    private int $menuId;

    /** @var array<string, int> Menu item ids by name. */
    private array $items;

    private int $pageId;

    /** A parent shown as a grid, with a page and a category below it. */
    #[\Override]
    public function set_up(): void
    {
        parent::set_up();
        wp_set_current_user(0);

        $this->menuId = wp_create_nav_menu('Header test');
        $this->pageId = self::factory()->post->create(['post_type' => 'page', 'post_title' => 'A page']);
        $termId       = self::factory()->category->create(['name' => 'A category']);

        $parent = $this->addItem(['menu-item-title' => 'Parent', 'menu-item-url' => '/parent/']);
        $this->items = [
            'parent'   => $parent,
            'page'     => $this->addItem([
                'menu-item-type'      => 'post_type',
                'menu-item-object'    => 'page',
                'menu-item-object-id' => $this->pageId,
                'menu-item-parent-id' => $parent,
            ]),
            'category' => $this->addItem([
                'menu-item-type'      => 'taxonomy',
                'menu-item-object'    => 'category',
                'menu-item-object-id' => $termId,
                'menu-item-parent-id' => $parent,
            ]),
            'gated'    => $this->addItem(['menu-item-title' => 'Gated', 'menu-item-url' => '/gated/']),
        ];

        update_post_meta($parent, 'mobile_submenu_type', 'custom_grid');
        update_post_meta($this->items['gated'], 'menu_auth_gate', '1');
    }

    /** @param array<string, int|string> $fields */
    private function addItem(array $fields): int
    {
        $id = wp_update_nav_menu_item($this->menuId, 0, ['menu-item-status' => 'publish', ...$fields]);
        $this->assertIsInt($id);

        return $id;
    }

    private function addImage(string $item): void
    {
        $id = self::factory()->attachment->create([
            'file'           => "2026/01/{$item}.jpg",
            'post_mime_type' => 'image/jpeg',
        ]);
        wp_update_attachment_metadata($id, ['width' => 154, 'height' => 154, 'file' => "2026/01/{$item}.jpg", 'sizes' => []]);
        update_post_meta($this->items[$item], 'images', (string) $id);
    }

    private function render(HeaderWalker $walker): HTMLDocument
    {
        return self::parse((string) wp_nav_menu([
            'menu'      => $this->menuId,
            'container' => '',
            'echo'      => false,
            'depth'     => 2,
            'walker'    => $walker,
        ]));
    }

    /** @return array<string, string|null> Link text => href. */
    private static function links(HTMLDocument $menu, string $selector = 'a'): array
    {
        $links = [];
        foreach ($menu->querySelectorAll($selector) as $link) {
            $links[trim($link->textContent)] = $link->getAttribute('href');
        }

        return $links;
    }

    /** @return array<string, array{HeaderWalker, string}> */
    public function walkers(): array
    {
        return [
            'desktop' => [new DesktopWalker(), 'ul.menu > li.menu-item-has-children > ul.sub-menu > li > a'],
            'mobile'  => [new MobileWalker(), 'ul.menu > li.menu-item-custom-grid > ul.mobile-submenu > li > a.mobile-submenu-item'],
        ];
    }

    /**
     * Pages and categories keep their title and address elsewhere than custom
     * links: not in the menu item's own post.
     *
     * @dataProvider walkers
     */
    public function test_a_page_and_a_category_in_the_submenu_have_text_and_address(HeaderWalker $walker, string $submenu): void
    {
        $termId = (int) get_post_meta($this->items['category'], '_menu_item_object_id', true);

        $this->assertSame(
            ['A page' => get_permalink($this->pageId), 'A category' => get_category_link($termId)],
            self::links($this->render($walker), $submenu)
        );
    }

    /** @dataProvider walkers */
    public function test_lists_hold_only_list_items(HeaderWalker $walker): void
    {
        $menu = $this->render($walker);

        $this->assertCount(0, $menu->querySelectorAll('ul > :not(li)'));
        $this->assertCount(0, $menu->querySelectorAll(':not(ul) > li'));
        $this->assertCount(4, $menu->querySelectorAll('li > a'));
    }

    /** @dataProvider walkers */
    public function test_only_guests_get_the_login_popup(HeaderWalker $walker): void
    {
        $gated = $this->render($walker)->querySelectorAll('[data-wp-on--click="' . self::GATE . '"]');
        $this->assertCount(1, $gated);
        $this->assertSame('/gated/', $gated->item(0)->getAttribute('href'));
        $this->assertSame('dialog', $gated->item(0)->getAttribute('aria-haspopup'));

        wp_set_current_user(self::factory()->user->create());
        $this->assertNull($this->render($walker)->querySelector('[data-wp-on--click], [aria-haspopup]'));
    }

    /** @dataProvider walkers */
    public function test_the_current_page_is_marked(HeaderWalker $walker): void
    {
        $this->assertNull($this->render($walker)->querySelector('[aria-current]'));

        $this->go_to((string) get_permalink($this->pageId));
        $current = $this->render($walker)->querySelectorAll('[aria-current]');

        $this->assertCount(1, $current);
        $this->assertSame('page', $current->item(0)->getAttribute('aria-current'));
        $this->assertSame('A page', trim($current->item(0)->textContent));
    }

    /** @dataProvider walkers */
    public function test_the_editors_link_options_are_kept(HeaderWalker $walker): void
    {
        $this->addItem([
            'menu-item-title'  => 'Out <b>&</b>',
            'menu-item-url'    => 'https://example.com/?a=1&b=2',
            'menu-item-target' => '_blank',
            'menu-item-xfn'    => 'nofollow',
        ]);
        $link = $this->render($walker)->querySelector('a[target="_blank"]');

        $this->assertNotNull($link);
        $this->assertSame('nofollow', $link->getAttribute('rel'));
        $this->assertSame('https://example.com/?a=1&b=2', $link->getAttribute('href'));
        $this->assertNull($link->querySelector('b'), 'a title is text');
    }

    /** @dataProvider walkers */
    public function test_a_tile_has_its_picture_and_a_caption(HeaderWalker $walker, string $submenu): void
    {
        $this->addImage('page');
        $menu  = $this->render($walker);
        $image = $menu->querySelector("{$submenu} > figure > img");

        $this->assertNotNull($image);
        $this->assertSame('', $image->getAttribute('alt'));
        $this->assertSame('lazy', $image->getAttribute('loading'));
        $this->assertSame('154', $image->getAttribute('width'));
        $this->assertSame('A page', $menu->querySelector("{$submenu} > figure > figcaption")?->textContent);
        // The other has no picture: text only.
        $this->assertSame('A category', $menu->querySelector("{$submenu} > span")?->textContent);
    }

    public function test_pictures_cost_the_same_queries_however_many(): void
    {
        $cost = function (): int {
            wp_cache_flush();
            $before = get_num_queries();
            $this->render(new DesktopWalker());

            return get_num_queries() - $before;
        };

        $this->addImage('page');
        $one = $cost();
        $this->addImage('category');
        $this->assertSame($one, $cost());

        $before = get_num_queries();
        $this->render(new MobileWalker());
        $this->assertSame(0, get_num_queries() - $before, 'the second menu on a page');
    }

    public function test_mobile_shows_a_submenu_only_as_a_grid(): void
    {
        delete_post_meta($this->items['parent'], 'mobile_submenu_type');

        $this->assertSame(['Parent' => '/parent/', 'Gated' => '/gated/'], self::links($this->render(new MobileWalker())));
        $this->assertCount(4, self::links($this->render(new DesktopWalker())));
    }

    public function test_mobile_leaves_out_hidden_items_with_their_submenus(): void
    {
        update_post_meta($this->items['parent'], '_menu_item_classes', ['hide-mobile']);

        $this->assertSame(['Gated' => '/gated/'], self::links($this->render(new MobileWalker())));
        $this->assertCount(4, self::links($this->render(new DesktopWalker())));
    }

    /** Both menus, the burger buttons and the popup on one page. */
    public function test_the_header_is_sound(): void
    {
        set_theme_mod('nav_menu_locations', ['menu-header' => $this->menuId]);
        ob_start();
        load_template(get_template_directory() . '/header.php', false);
        $header = HTMLDocument::createFromString((string) ob_get_clean(), LIBXML_NOERROR);

        $this->assertControlsAreNamed($header);
        $this->assertIdsMatch($header);
        $this->assertCount(2, $header->querySelectorAll('header nav[aria-label] > ul'));
        $this->assertSame('false', $header->querySelector('button[aria-controls="mobile-menu"]')?->getAttribute('aria-expanded'));
    }

    public function test_images_are_cleaned_as_wordpress_does(): void
    {
        $image = '<img src="a.jpg" alt="" title="t" loading="lazy">';

        $this->assertStringContainsString('loading="lazy"', wp_kses_post($image));
        $this->assertStringContainsString('title="t"', wp_kses_post($image));
        $this->assertSame('', wp_kses($image, 'pre_comment_content'));
    }
}
