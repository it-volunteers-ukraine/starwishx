<?php

/**
 * Shared views before hydration: the templates that print them are not run
 * through wp_interactivity_process_directives(), so the plain attributes are
 * all a browser or screen reader gets until the store loads. Parsed with
 * PHP 8.4's WHATWG HTML parser (Dom\HTMLDocument), as a browser would.
 *
 * File: tests/php/Shared/ViewMarkupTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Shared;

use Dom\HTMLDocument;
use Shared\View\CollapsibleList;
use Shared\View\PasswordToggle;
use Shared\View\SelectDropdown;
use WP_UnitTestCase;

final class ViewMarkupTest extends WP_UnitTestCase
{
    private static function parse(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString('<!DOCTYPE html><body>' . $html, LIBXML_NOERROR);
    }

    public function test_password_toggle_starts_with_one_face_and_one_name(): void
    {
        $doc   = self::parse(PasswordToggle::render('actions.x.toggle', 'state.x.isVisible'));
        $faces = $doc->querySelectorAll('button.btn-hide-pw > span');

        $this->assertCount(2, $faces);
        $this->assertFalse($faces[0]->hasAttribute('hidden'), 'Show face is visible at first');
        $this->assertTrue($faces[1]->hasAttribute('hidden'), 'Hide face is hidden at first');
        $this->assertSame('Show password', trim($faces[0]->textContent));
    }

    public function test_collapsible_list_is_one_list_collapsed_before_hydration(): void
    {
        $items = array_map(static fn(int $i): string => "Item {$i}", range(1, 8));
        $doc   = self::parse(CollapsibleList::render($items, 'tag-x', 3));

        $lists = $doc->querySelectorAll('ul');
        $this->assertCount(1, $lists, 'one list, so its size is announced once');
        $this->assertCount(8, $doc->querySelectorAll('ul > li'));
        $this->assertCount(5, $doc->querySelectorAll('ul > li[hidden]'));

        $button = $doc->querySelector('button.collapsible__toggle');
        $this->assertNotNull($button);
        $this->assertSame('false', $button->getAttribute('aria-expanded'));
        $this->assertSame($lists[0]->getAttribute('id'), $button->getAttribute('aria-controls'));
        $this->assertNotSame('', (string) $lists[0]->getAttribute('id'));
    }

    public function test_short_collapsible_list_has_no_toggle(): void
    {
        $doc = self::parse(CollapsibleList::render(['A', 'B', '', 'C'], 'tag-x', 3));

        $this->assertCount(3, $doc->querySelectorAll('ul > li'));
        $this->assertNull($doc->querySelector('button'));
    }

    public function test_select_dropdown_has_no_dangling_ids(): void
    {
        $html = SelectDropdown::render(
            [
                ['label' => '12', 'url' => 'https://example.com/?per_page=12', 'is_current' => true],
                ['label' => '24', 'url' => 'https://example.com/?per_page=24'],
            ],
            ['label' => 'Per page']
        );
        $doc = self::parse($html);

        $this->assertNull($doc->querySelector('[id]'));
        $this->assertSame('Per page: 12', $doc->querySelector('summary')?->getAttribute('aria-label'));
        $this->assertNotNull($doc->querySelector('span.is-current[aria-current="true"]'));
        $this->assertCount(1, $doc->querySelectorAll('a.sw-select__option'));
    }
}
