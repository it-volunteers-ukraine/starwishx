<?php
// File: inc/launchpad/Api/AbstractPostingController.php

declare(strict_types=1);

namespace Launchpad\Api;

use Launchpad\Services\ProfileService;
use WP_REST_Request;
use WP_Error;

/**
 * Base for the endpoints that write opportunities, or upload their
 * documents: only a user with a complete profile (name and phone) may - the
 * same rule that promotes a subscriber to contributor.
 */
abstract class AbstractPostingController extends AbstractLaunchpadController
{
    public function __construct(protected readonly ProfileService $profileService) {}

    /**
     * Permission callback: logged in + wp_rest nonce + a complete profile.
     *
     * The nonce closes the non-cookie auth bypass that would otherwise let a
     * leaked Application Password flood these endpoints from a headless
     * script — see AbstractApiController::checkLoggedInWithNonce.
     */
    public function checkCanPostWithNonce(WP_REST_Request $request): bool|WP_Error
    {
        $loggedIn = $this->checkLoggedInWithNonce($request);
        if ($loggedIn !== true) {
            return $loggedIn;
        }

        if (!$this->profileService->isProfileComplete(get_current_user_id())) {
            return $this->error(
                __('Please complete your profile (name and phone) before posting opportunities.', 'starwishx'),
                403,
                'profile_incomplete'
            );
        }

        return true;
    }
}
