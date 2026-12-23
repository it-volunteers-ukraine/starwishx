<?php

declare(strict_types=1);

namespace Shared\Core;

use Shared\Contracts\RegistryInterface;

/**
 * Base class for registries that manage collections of items with priorities.
 */
abstract class AbstractRegistry implements RegistryInterface
{
    /** @var array<string, array{instance: object, priority: int}> */
    private array $items = [];

    public function register(string $id, object $instance, int $priority = 10): void
    {
        $this->items[$id] = [
            'instance' => $instance,
            'priority' => $priority,
        ];
    }

    public function get(string $id): ?object
    {
        return $this->items[$id]['instance'] ?? null;
    }

    public function has(string $id): bool
    {
        return isset($this->items[$id]);
    }

    /**
     * @return array<string, object>
     */
    public function getAll(): array
    {
        // uasort() is stable (PHP 8.0+): equal priorities keep registration order.
        uasort($this->items, static fn(array $a, array $b): int => $a['priority'] <=> $b['priority']);
        return array_map(static fn(array $item): object => $item['instance'], $this->items);
    }
}
