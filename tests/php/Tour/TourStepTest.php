<?php

/**
 * TourStep: what a step sends the store, the checks on what it's given,
 * and the registered tours' steps.
 *
 * File: tests/php/Tour/TourStepTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Tour;

use InvalidArgumentException;
use Tour\Core\AdvanceOn;
use Tour\Core\TourStep;
use Tour\Enums\Placement;
use WP_UnitTestCase;

final class TourStepTest extends WP_UnitTestCase
{
    public function test_a_centered_step_sends_only_the_base_keys(): void
    {
        $step = new TourStep(id: 'welcome', title: 'Hi', text: 'Text');

        $this->assertSame(
            ['id' => 'welcome', 'title' => 'Hi', 'text' => 'Text', 'attachTo' => null, 'panel' => null, 'view' => null],
            $step->toArray()
        );
    }

    public function test_a_full_step_sends_every_option(): void
    {
        $step = new TourStep(
            id: 'fields',
            title: 'Fields',
            text: 'Text',
            target: '#name',
            on: Placement::RIGHT_START,
            panel: 'profile',
            view: 'profile',
            extraHighlights: ['.phone'],
            advanceOn: new AdvanceOn('.save'),
            condition: 'panels.profile.isLocked',
            conditionNegate: true,
        );

        $this->assertSame([
            'id'              => 'fields',
            'title'           => 'Fields',
            'text'            => 'Text',
            'attachTo'        => ['element' => '#name', 'on' => 'right-start'],
            'panel'           => 'profile',
            'view'            => 'profile',
            'extraHighlights' => ['.phone'],
            'advanceOn'       => ['selector' => '.save', 'event' => 'click'],
            'condition'       => 'panels.profile.isLocked',
            'conditionNegate' => true,
        ], $step->toArray());
    }

    public function test_extra_highlights_must_be_a_list_of_selectors(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TourStep(id: 'x', title: 't', text: 't', extraHighlights: ['.a', 42]);
    }

    public function test_extra_highlights_must_be_a_list(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TourStep(id: 'x', title: 't', text: 't', extraHighlights: ['first' => '.a']);
    }

    public function test_placements_are_shepherds(): void
    {
        // Shepherd's PopperPlacement has 15 values; a corner like
        // "bottom-left" is invalid there.
        $this->assertCount(15, Placement::cases());
        $this->assertNull(Placement::tryFrom('bottom-left'));
    }

    public function test_every_registered_tour_has_unique_step_ids(): void
    {
        $userId = self::factory()->user->create();

        foreach (\tour()->registry()->getAll() as $id => $scenario) {
            $ids = array_map(static fn(TourStep $step): string => $step->id, $scenario->getSteps($userId));
            $this->assertNotEmpty($ids, "{$id} has no steps");
            $this->assertSame(array_unique($ids), $ids, "{$id} repeats a step id");
        }
    }
}
