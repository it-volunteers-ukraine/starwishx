<?php
// file inc/launchpad/Panels/AbstractPanel.php
declare(strict_types=1);

namespace Launchpad\Panels;

use Shared\Core\Traits\BufferedRenderTrait;
use Launchpad\Contracts\PanelInterface;
use Shared\View\FieldError;

abstract class AbstractPanel implements PanelInterface
{
    use BufferedRenderTrait;

    /**
     * Converts 'my-panel-id' to 'isMyPanelIdActive'
     */
    #[\Override]
    public function getStateKey(): string
    {
        $id = $this->getId();
        // Standardize: remove non-alphanumeric, camelCase it.
        $camel = str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $id)));
        return 'is' . $camel . 'Active';
    }

    protected function statePath(string $key): string
    {
        return sprintf('state.panels.%s.%s', $this->getId(), $key);
    }

    /**
     * The attributes that tie the control `$id` to its field's inline error
     * (state.invalid: coreGetters in Assets/core/getters.ts).
     *
     * @param string $describedBy Ids of other texts about it, e.g. a hint.
     */
    protected function invalidAttributes(string $id, string $field, string $describedBy = ''): string
    {
        return FieldError::attributes($id, "state.invalid.{$this->getId()}.{$field}", $describedBy);
    }

    /**
     * A field's inline error, after the control `$id`.
     */
    protected function fieldError(string $id, string $field): string
    {
        return FieldError::message($id, $this->statePath("fieldErrors.{$field}"));
    }

    #[\Override]
    public function getIcon(): string
    {
        return 'icon-settings';
    }
}
