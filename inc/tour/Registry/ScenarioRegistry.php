<?php
// File: inc/tour/Registry/ScenarioRegistry.php

declare(strict_types=1);

namespace Tour\Registry;

use InvalidArgumentException;
use Shared\Core\AbstractRegistry;
use Tour\Contracts\ScenarioInterface;

/**
 * The registered tours, keyed by ScenarioInterface::getId().
 *
 * @method ScenarioInterface|null get(string $id)
 * @method array<string, ScenarioInterface> getAll()
 */
final class ScenarioRegistry extends AbstractRegistry
{
    /**
     * Register a tour under its own id.
     */
    public function add(ScenarioInterface $scenario, int $priority = 10): void
    {
        parent::register($scenario->getId(), $scenario, $priority);
    }

    /**
     * RegistryInterface's form, kept for `tour_register_scenarios` callbacks.
     * The id must be the scenario's own: buildScenarioData() keys the store
     * by registry id, and a second spelling would drift from getId().
     */
    #[\Override]
    public function register(string $id, object $scenario, int $priority = 10): void
    {
        if (!$scenario instanceof ScenarioInterface) {
            throw new InvalidArgumentException('Scenario must implement ScenarioInterface');
        }
        if ($id !== $scenario->getId()) {
            throw new InvalidArgumentException(
                "Scenario registered as \"{$id}\" but its getId() is \"{$scenario->getId()}\"."
            );
        }
        parent::register($id, $scenario, $priority);
    }
}
