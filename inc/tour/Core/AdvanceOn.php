<?php
// File: inc/tour/Core/AdvanceOn.php

declare(strict_types=1);

namespace Tour\Core;

/**
 * Advance the tour when the user does this on the page - say, clicks the
 * highlighted button - instead of the tooltip's Next. Shepherd's
 * `advanceOn` step option.
 */
final readonly class AdvanceOn
{
    /**
     * @param string $selector The element to listen on; it must exist when the step shows.
     * @param string $event    A DOM event name.
     */
    public function __construct(
        public string $selector,
        public string $event = 'click',
    ) {}

    /** @return array{selector: string, event: string} */
    public function toArray(): array
    {
        return ['selector' => $this->selector, 'event' => $this->event];
    }
}
