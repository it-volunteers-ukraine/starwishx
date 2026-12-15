<?php

/**
 * Checks on markup the server renders for the Interactivity API: what a
 * screen reader needs of a form, and what Preact needs of a list.
 *
 * File: tests/php/Support/ChecksMarkup.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Support;

use Dom\Element;
use Dom\HTMLDocument;

trait ChecksMarkup
{
    /**
     * The markup as a document. A <template>'s content is not part of one,
     * so the lists' items are read as if they were outside.
     */
    protected static function parse(string $html): HTMLDocument
    {
        $html = str_replace(['<template', '</template>'], ['<div data-template', '</div>'], $html);
        return HTMLDocument::createFromString('<!doctype html><body>' . $html, LIBXML_NOERROR);
    }

    /**
     * Every input, textarea, select and button says what it is. One that is
     * always hidden (the file input a button opens) has nobody to say it to.
     */
    protected function assertControlsAreNamed(HTMLDocument $document): void
    {
        $unnamed = [];
        foreach ($document->querySelectorAll('input:not([type="hidden"]), textarea, select, button') as $control) {
            $isAlwaysHidden = $control->hasAttribute('hidden') && !$control->hasAttribute('data-wp-bind--hidden');
            if (!$isAlwaysHidden && !self::isNamed($document, $control)) {
                $unnamed[] = trim(strtok($document->saveHtml($control), '>')) . '>';
            }
        }
        $this->assertSame([], $unnamed, 'controls without a name');
    }

    /** No id twice, and every id that is pointed at exists. */
    protected function assertIdsMatch(HTMLDocument $document): void
    {
        $ids = [];
        foreach ($document->querySelectorAll('[id]') as $element) {
            $ids[] = $element->getAttribute('id');
        }
        $this->assertSame([], array_keys(array_filter(array_count_values($ids), static fn(int $n): bool => $n > 1)), 'duplicate ids');

        $missing = [];
        foreach (['for', 'aria-describedby', 'aria-labelledby', 'aria-controls'] as $attribute) {
            foreach ($document->querySelectorAll("[{$attribute}]") as $element) {
                foreach (preg_split('/\s+/', (string) $element->getAttribute($attribute), -1, PREG_SPLIT_NO_EMPTY) as $id) {
                    if (!in_array($id, $ids, true)) {
                        $missing[] = "{$attribute}=\"{$id}\"";
                    }
                }
            }
        }
        $this->assertSame([], $missing, 'ids that are pointed at but missing');
    }

    /**
     * Every list has a key. Without one Preact matches items by position, and
     * a change above moves focus and checked boxes to another item.
     */
    protected function assertListsAreKeyed(HTMLDocument $document): void
    {
        $lists = 0;
        $unkeyed = [];
        foreach ($document->querySelectorAll('[data-template]') as $template) {
            $names = $template->getAttributeNames();
            $each = array_find($names, static fn(string $name): bool => preg_match('/^data-wp-each(--(?!child$|key$).+|--child)?$/', $name) === 1);
            if ($each === null) {
                continue;
            }
            $lists++;
            if (!$template->hasAttribute('data-wp-each-key')) {
                $unkeyed[] = $each . '="' . $template->getAttribute($each) . '"';
            }
        }
        $this->assertGreaterThan(0, $lists, 'no list found');
        $this->assertSame([], $unkeyed, 'lists without data-wp-each-key');
    }

    private static function isNamed(HTMLDocument $document, Element $control): bool
    {
        if (array_any(
            ['aria-label', 'aria-labelledby', 'title'],
            static fn(string $name): bool => trim((string) $control->getAttribute($name)) !== ''
        )) {
            return true;
        }
        // A button's name is its content, which the store may fill in.
        if ($control->localName === 'button') {
            return trim($control->textContent) !== ''
                || $control->hasAttribute('data-wp-text')
                || $control->querySelector('[data-wp-text]') !== null;
        }
        $id = (string) $control->getAttribute('id');

        return $control->closest('label') !== null
            || ($id !== '' && $document->querySelector("label[for=\"{$id}\"]") !== null);
    }
}
