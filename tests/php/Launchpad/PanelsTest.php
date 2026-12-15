<?php

/**
 * The Launchpad panels' markup: every control has a name, every id that is
 * pointed at exists, every list has a key - and each field whose error the
 * store sets has a place for it, tied to the control.
 *
 * File: tests/php/Launchpad/PanelsTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Launchpad;

use Dom\HTMLDocument;
use Launchpad\Contracts\PanelInterface;
use Starwishx\Tests\Support\ChecksMarkup;

final class PanelsTest extends LaunchpadTestCase
{
    use ChecksMarkup;

    private function panel(string $id): PanelInterface
    {
        $panel = \launchpad()->registry()->get($id);
        $this->assertNotNull($panel, "no {$id} panel registered");
        return $panel;
    }

    private function document(string $id): HTMLDocument
    {
        $panel = $this->panel($id);
        $panel->getInitialState(get_current_user_id()); // the view it settles on
        return self::parse($panel->render());
    }

    /** @return array<string, array{string}> */
    public static function panels(): array
    {
        return ['opportunities' => ['opportunities'], 'profile' => ['profile'], 'favorites' => ['favorites']];
    }

    /** @dataProvider panels */
    public function test_markup(string $id): void
    {
        $this->contributor();
        $document = $this->document($id);

        $this->assertControlsAreNamed($document);
        $this->assertIdsMatch($document);
        $this->assertListsAreKeyed($document);
    }

    /**
     * The fields the stores and the REST validators report (opportunities:
     * checkForm() in the store, validateForSubmission(); profile: save(),
     * updateProfile()).
     *
     * @return array<string, array{string, list<string>}>
     */
    public static function fieldsWithErrors(): array
    {
        return [
            'opportunities' => ['opportunities', [
                'title', 'company', 'date_ends', 'sourcelink', 'application_form',
                'category', 'beneficiaries', 'description', 'document',
            ]],
            'profile' => ['profile', [
                'firstName', 'lastName', 'phone', 'nickname', 'telegram', 'userUrl',
            ]],
        ];
    }

    /**
     * @dataProvider fieldsWithErrors
     * @param list<string> $fields
     */
    public function test_each_error_describes_its_control(string $id, array $fields): void
    {
        $this->contributor();
        $document = $this->document($id);

        foreach ($fields as $field) {
            $error = $document->querySelector("[data-wp-text=\"state.panels.{$id}.fieldErrors.{$field}\"]");
            $this->assertNotNull($error, "{$field}: no error");
            $this->assertNull($error->closest('label'), "{$field}: the error is part of a label");
            $this->assertTrue($error->hasAttribute('hidden'), "{$field}: shown before it is set");

            $errorId = (string) $error->getAttribute('id');
            $this->assertNotNull(
                $document->querySelector("[aria-describedby~=\"{$errorId}\"]"),
                "{$field}: nothing is described by #{$errorId}"
            );
        }
    }
}
