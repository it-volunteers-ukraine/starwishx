<?php
// File: inc/tour/Core/TourStep.php

declare(strict_types=1);

namespace Tour\Core;

use InvalidArgumentException;
use Tour\Enums\Placement;

/**
 * One step of a tour, as a scenario declares it (ScenarioInterface::getSteps()).
 *
 * toArray() is what the store receives: TourStep in inc/tour/Assets/types.ts,
 * the shape pinned in tests/fixtures/tour-state.json.
 */
final readonly class TourStep
{
    /**
     * @param string       $title           Translated; Shepherd renders it as HTML.
     * @param string       $text            Translated; Shepherd renders it as HTML.
     * @param ?string      $target          CSS selector of the element to attach to; null: a centered step.
     * @param Placement    $on              Where the tooltip sits against the target.
     * @param ?string      $panel           The Launchpad panel to switch to first; null: stay.
     * @param ?string      $view            The view within the panel (?view=, or "profile" for profile edit mode).
     * @param list<string> $extraHighlights More cutouts in the overlay, without a tooltip.
     * @param ?string      $condition       A dot path into the launchpad state; the step is skipped while it's falsy.
     * @param bool         $conditionNegate Skip while the path is truthy instead.
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $text,
        public ?string $target = null,
        public Placement $on = Placement::BOTTOM,
        public ?string $panel = null,
        public ?string $view = null,
        public array $extraHighlights = [],
        public ?AdvanceOn $advanceOn = null,
        public ?string $condition = null,
        public bool $conditionNegate = false,
    ) {
        // array_all() passes ($value, $key): is_string(...) would get both.
        if (!array_is_list($extraHighlights) || !array_all($extraHighlights, static fn(mixed $s): bool => is_string($s))) {
            throw new InvalidArgumentException("Tour step \"{$id}\": extraHighlights must be a list of selectors.");
        }
    }

    /**
     * The step as the store reads it. The optional keys appear only when
     * set, as the scenarios' array literals wrote them.
     *
     * @return array{
     *     id: string,
     *     title: string,
     *     text: string,
     *     attachTo: array{element: string, on: string}|null,
     *     panel: string|null,
     *     view: string|null,
     *     extraHighlights?: list<string>,
     *     advanceOn?: array{selector: string, event: string},
     *     condition?: string,
     *     conditionNegate?: bool,
     * }
     */
    public function toArray(): array
    {
        $step = [
            'id'       => $this->id,
            'title'    => $this->title,
            'text'     => $this->text,
            'attachTo' => $this->target === null
                ? null
                : ['element' => $this->target, 'on' => $this->on->value],
            'panel'    => $this->panel,
            'view'     => $this->view,
        ];

        if ($this->extraHighlights !== []) {
            $step['extraHighlights'] = $this->extraHighlights;
        }
        if ($this->advanceOn !== null) {
            $step['advanceOn'] = $this->advanceOn->toArray();
        }
        if ($this->condition !== null) {
            $step['condition']       = $this->condition;
            $step['conditionNegate'] = $this->conditionNegate;
        }

        return $step;
    }
}
