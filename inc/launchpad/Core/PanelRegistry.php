<?php
// File: inc/launchpad/Core/PanelRegistry.php

declare(strict_types=1);

namespace Launchpad\Core;

use Shared\Core\AbstractRegistry;
use Launchpad\Contracts\PanelInterface;

final class PanelRegistry extends AbstractRegistry
{
    #[\Override]
    public function register(string $id, object $instance, int $priority = 10): void
    {
        if (!$instance instanceof PanelInterface) {
            throw new \InvalidArgumentException(
                sprintf('Panel must implement PanelInterface, got %s', $instance::class)
            );
        }
        parent::register($id, $instance, $priority);
    }

    /** @return array<string, PanelInterface> */
    #[\Override]
    public function getAll(): array
    {
        return parent::getAll();
    }

    #[\Override]
    public function get(string $id): ?PanelInterface
    {
        return parent::get($id);
    }
}
