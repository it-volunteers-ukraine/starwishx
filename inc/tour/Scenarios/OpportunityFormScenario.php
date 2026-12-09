<?php
// File: inc/tour/Scenarios/OpportunityFormScenario.php

declare(strict_types=1);

namespace Tour\Scenarios;

use Tour\Contracts\ScenarioInterface;
use Tour\Core\AdvanceOn;
use Tour\Core\TourStep;
use Tour\Enums\Placement;

/**
 * "How to Create an Opportunity" tour for Contributors.
 *
 * Walks contributors through the opportunity creation form,
 * explaining each required field and the submission process.
 *
 * Available only for contributors (profile complete, not locked).
 */
final class OpportunityFormScenario implements ScenarioInterface
{
    #[\Override]
    public function getId(): string
    {
        return 'opportunity-form';
    }

    #[\Override]
    public function getLabel(): string
    {
        return __('Opportunity Form Guide', 'starwishx');
    }

    #[\Override]
    public function getContext(): string
    {
        return 'launchpad';
    }

    #[\Override]
    public function isAvailable(int $userId): bool
    {
        $user = get_userdata($userId);

        return $user && in_array('contributor', $user->roles, true);
    }

    #[\Override]
    public function getSteps(int $userId): array
    {
        return [
            // Step 1 — Add button (on list view)
            // advanceOn lets the user click the highlighted Add button directly
            // and have the tour follow them into the form view, instead of
            // leaving this step's tooltip stranded over the now-hidden list.
            new TourStep(
                id: 'add-button',
                title: __('Share an Opportunity', 'starwishx'),
                text: __('Ready to help? Click this button to create a new opportunity and share it with people who may benefit.', 'starwishx'),
                target: '.btn-opportunity__add',
                on: Placement::BOTTOM,
                panel: 'opportunities',
                advanceOn: new AdvanceOn('.btn-opportunity__add', 'click'),
            ),
            // Step 2 — Title field (opens form view)
            new TourStep(
                id: 'title-field',
                title: __('Title', 'starwishx'),
                text: __('Give your opportunity a clear, descriptive title. This is the first thing people will see when browsing.', 'starwishx'),
                target: '#opportunity-title',
                on: Placement::BOTTOM,
                panel: 'opportunities',
                view: 'add',
            ),
            // Step 3 — Organization
            new TourStep(
                id: 'company-field',
                title: __('Organization', 'starwishx'),
                text: __('Enter the name of the organization providing this opportunity — whether it\'s an NGO, foundation, government body, or another entity.', 'starwishx'),
                target: '#opportunity-company',
                on: Placement::BOTTOM,
                panel: 'opportunities',
                view: 'add',
            ),
            // Step 4 — Source link
            new TourStep(
                id: 'source-link',
                title: __('Source Link', 'starwishx'),
                text: __('Add a link to the original source — the organization\'s website or the page with official details about this opportunity. This helps verify its authenticity.', 'starwishx'),
                target: '#opportunity-sourcelink',
                on: Placement::BOTTOM,
                panel: 'opportunities',
                view: 'add',
            ),
            // Step 5 — Categories
            new TourStep(
                id: 'categories',
                title: __('Categories', 'starwishx'),
                text: __('Select one or more categories that describe this opportunity. Good categorization helps people find what they need faster.', 'starwishx'),
                target: '.category-group-container',
                on: Placement::TOP,
                panel: 'opportunities',
                view: 'add',
            ),
            // Step 6 — Beneficiaries
            new TourStep(
                id: 'beneficiaries',
                title: __('Beneficiaries', 'starwishx'),
                text: __('Choose who this opportunity is intended for — the groups of people who can benefit from it.', 'starwishx'),
                target: '.checkbox-group.launchpad-grid-3-col',
                on: Placement::TOP,
                panel: 'opportunities',
                view: 'add',
            ),
            // Step 7 — Description
            new TourStep(
                id: 'description',
                title: __('Description', 'starwishx'),
                text: __('Describe the opportunity in detail — what it offers, who can apply, and how to participate. Be clear and specific to help people understand if it\'s right for them.', 'starwishx'),
                target: '#opportunity-description',
                on: Placement::TOP,
                panel: 'opportunities',
                view: 'add',
            ),
            // Step 8 — Form actions
            new TourStep(
                id: 'form-actions',
                title: __('Save or Submit', 'starwishx'),
                text: __('Save a draft to continue later, or submit for review when you\'re ready. Our team reviews each opportunity within 1–2 business days to ensure accuracy before publishing.', 'starwishx'),
                target: '.form-actions',
                on: Placement::TOP,
                panel: 'opportunities',
                view: 'add',
            ),
            // Step 9 — Completion
            new TourStep(
                id: 'complete',
                title: __('You\'re Ready!', 'starwishx'),
                text: __('That\'s everything you need to know. Go ahead and create your first opportunity — every submission helps people find the support they need.', 'starwishx'),
            ),
        ];
    }
}
