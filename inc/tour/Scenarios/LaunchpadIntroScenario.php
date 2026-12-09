<?php
// File: inc/tour/Scenarios/LaunchpadIntroScenario.php

declare(strict_types=1);

namespace Tour\Scenarios;

use Tour\Contracts\ScenarioInterface;
use Tour\Core\TourStep;
use Tour\Enums\Placement;

/**
 * "Welcome to StarWishX" tour for Subscribers (newcomers).
 *
 * Guides new users through the dashboard, explains available features,
 * and directs them to complete their profile to unlock contributor role.
 *
 * Available only for subscribers — contributors get OpportunityFormScenario.
 */
final class LaunchpadIntroScenario implements ScenarioInterface
{
    #[\Override]
    public function getId(): string
    {
        return 'launchpad-intro';
    }

    #[\Override]
    public function getLabel(): string
    {
        return __('Welcome Tour', 'starwishx');
    }

    #[\Override]
    public function getContext(): string
    {
        return 'launchpad';
    }

    /** Subscriber-only — contributors have their own tour. */
    #[\Override]
    public function isAvailable(int $userId): bool
    {
        $user = get_userdata($userId);

        return $user && in_array('subscriber', $user->roles, true);
    }

    #[\Override]
    public function getSteps(int $userId): array
    {
        return [
            // Step 1 — Centered welcome modal
            new TourStep(
                id: 'welcome',
                title: __('Welcome to StarWishX!', 'starwishx'),
                text: __('StarWishX is a platform where people and organizations around the world share free humanitarian opportunities to support Ukrainian people. Let us show you around — it will only take a moment.', 'starwishx'),
            ),
            // Step 2 — Sidebar navigation
            new TourStep(
                id: 'sidebar',
                title: __('Your Launchpad', 'starwishx'),
                text: __('This is your personal space on StarWishX. Use these tabs to navigate between sections of your dashboard.', 'starwishx'),
                target: '.launchpad-tabs',
                on: Placement::RIGHT,
            ),
            // Step 3 — Opportunities panel (locked state for subscribers)
            new TourStep(
                id: 'opportunities',
                title: __('Opportunities', 'starwishx'),
                text: __('Browse free opportunities published by organizations and individuals. You can comment, rate, and save the ones that interest you. Want to share an opportunity yourself? We just need a bit more information about you first.', 'starwishx'),
                target: '.launchpad-panel--onboarding',
                on: Placement::BOTTOM,
                panel: 'opportunities',
            ),
            // Step 4 — Favorites tab
            new TourStep(
                id: 'favorites',
                title: __('Favorites', 'starwishx'),
                text: __('Found something helpful? Save opportunities to your Favorites so you can find them quickly later.', 'starwishx'),
                target: '.launchpad-tab[data-panel-id="favorites"]',
                on: Placement::RIGHT,
            ),
            // Step 5 — Notifications tab
            new TourStep(
                id: 'notifications',
                title: __('Notifications', 'starwishx'),
                text: __('Your activity feed — you\'ll get updates here when someone responds to your comments.', 'starwishx'),
                target: '.launchpad-tab[data-panel-id="chat"]',
                on: Placement::RIGHT,
            ),
            // Step 6 — Profile card overview (switches to profile panel)
            new TourStep(
                id: 'profile-overview',
                title: __('Your Profile', 'starwishx'),
                text: __('Here is your profile overview. To unlock all features — including the ability to share opportunities — you\'ll need to complete a few details.', 'starwishx'),
                target: '.profile-card',
                on: Placement::BOTTOM,
                panel: 'profile',
            ),
            // Step 7 — Required fields (switches to edit view, highlights Name + Phone)
            new TourStep(
                id: 'required-fields',
                title: __('Name & Contact', 'starwishx'),
                text: __('We need your name and phone number — the fields marked with an asterisk. This information stays private with the StarWishX team for verification purposes. Other visitors only see your chosen display name.', 'starwishx'),
                target: '#lp-first-name',
                on: Placement::BOTTOM,
                panel: 'profile',
                view: 'profile',
                extraHighlights: ['.form-field--phone'],
            ),
            // Step 8 — Completion
            new TourStep(
                id: 'complete',
                title: __('You\'re Almost There!', 'starwishx'),
                text: __('Once you fill in your name and phone, you\'ll be able to share free opportunities with people who need them. Start by completing your profile — and you can retake this tour anytime.', 'starwishx'),
            ),
        ];
    }
}
