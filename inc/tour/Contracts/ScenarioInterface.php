<?php
// File: inc/tour/Contracts/ScenarioInterface.php

declare(strict_types=1);

namespace Tour\Contracts;

use Tour\Core\TourStep;

/**
 * A tour. Registered with ScenarioRegistry::add() (built-in) or, from other
 * modules, on the `tour_register_scenarios` action.
 */
interface ScenarioInterface
{
    /** The tour's id: its registry key, its REST `tourId` and its user-meta entry. */
    public function getId(): string;

    public function getLabel(): string;

    /**
     * Context where this tour applies (e.g., 'launchpad', 'listing').
     */
    public function getContext(): string;

    /**
     * The steps, in order, with translated text. Step ids must be unique
     * within the tour.
     *
     * @return list<TourStep>
     */
    public function getSteps(int $userId): array;

    /**
     * Whether this tour is available for the given user.
     */
    public function isAvailable(int $userId): bool;
}
