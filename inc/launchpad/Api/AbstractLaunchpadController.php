<?php
// File: inc/launchpad/Api/AbstractLaunchpadController.php

declare(strict_types=1);

namespace Launchpad\Api;

use Shared\Core\AbstractApiController as BaseController;
use WP_REST_Request;
use WP_Error;

/**
 * The specific base for all Launchpad module endpoints.
 */
abstract class AbstractLaunchpadController extends BaseController
{
    /**
     * Authoritative namespace for this specific module.
     */
    #[\Override]
    protected $namespace = 'launchpad/v1';

    /**
     * The {id} of the route itself, 0 for a route without one.
     *
     * Not get_param('id'): that prefers an `id` sent in the body or the
     * query string to the one in the URL.
     */
    protected function routeId(WP_REST_Request $request): int
    {
        return (int) ($request->get_url_params()['id'] ?? 0);
    }

    /**
     * Is the post in the route ({id}) the current user's own?
     */
    protected function checkPostOwner(WP_REST_Request $request): bool
    {
        // get_post(0) would be the current post
        $postId = $this->routeId($request);
        $post   = $postId && is_user_logged_in() ? get_post($postId) : null;

        return $post !== null && (int) $post->post_author === get_current_user_id();
    }

    /**
     * Composite: ownership check + wp_rest nonce.
     *
     * Same rationale as AbstractApiController::checkLoggedInWithNonce —
     * binds the request to a page-load origin so non-cookie auth paths
     * (Application Passwords, JWT) can't be used to read another user's
     * content with a leaked token and no browser session.
     */
    public function checkPostOwnerWithNonce(WP_REST_Request $request): bool|WP_Error
    {
        if (!$this->checkPostOwner($request)) {
            return false;
        }

        return $this->checkRestNonce($request);
    }
}
