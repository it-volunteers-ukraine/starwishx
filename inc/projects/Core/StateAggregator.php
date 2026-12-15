<?php

/**
 * Projects — State Aggregator
 *
 * Builds the Interactivity API state for a single project page.
 * File: inc/projects/Core/StateAggregator.php
 */

declare(strict_types=1);

namespace Projects\Core;

use Projects\Services\ProjectsService;

final readonly class StateAggregator
{
    public function __construct(private ProjectsService $service) {}

    /**
     * Aggregate state for SSR hydration.
     *
     * @param int $userId Current user ID (0 = guest)
     */
    public function aggregate(int $postId, int $userId = 0): array
    {
        $cards = $this->service->getRelatedCards($postId, $userId);

        return [
            'activeTab'      => 'about',
            'isUserLoggedIn' => $userId > 0,
            ...$cards,
            'counts'         => array_map(count(...), $cards),
        ];
    }
}
