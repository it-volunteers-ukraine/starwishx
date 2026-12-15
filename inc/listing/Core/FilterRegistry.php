<?php
// file: inc/listing/Core/FilterRegistry.php
declare(strict_types=1);

namespace Listing\Core;

use Shared\Core\AbstractRegistry;
use Listing\Contracts\FilterInterface;

final class FilterRegistry extends AbstractRegistry
{
    #[\Override]
    public function register(string $id, object $instance, int $priority = 10): void
    {
        if (!$instance instanceof FilterInterface) {
            throw new \InvalidArgumentException(
                sprintf('Filter must implement FilterInterface, got %s', $instance::class)
            );
        }
        parent::register($id, $instance, $priority);
    }

    /** @return array<string, FilterInterface> */
    #[\Override]
    public function getAll(): array
    {
        return parent::getAll();
    }
}
