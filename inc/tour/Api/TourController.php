<?php
// File: inc/tour/Api/TourController.php

declare(strict_types=1);

namespace Tour\Api;

use Shared\Core\AbstractApiController;
use Tour\Core\TourCore;
use Tour\Enums\TourProgress;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * tour/v1: the tours a user gets, and their record of finished ones.
 *
 *   GET  scenarios   the user's tours (after a role change)
 *   POST complete    {tourId}  the user finished a tour
 *   POST dismiss     {tourId}  the user skipped it
 *   POST reset       {tourId}  a retake: forget both
 *
 * All need a logged-in user and the REST nonce.
 */
final class TourController extends AbstractApiController
{
    protected $namespace = 'tour/v1';

    // Shared bucket for complete/dismiss/reset — rotating endpoints
    // shouldn't multiply the budget. Tour state changes are once-per-user
    // events, so 60/hr is generous for legitimate use.
    private const int STATE_RATE_LIMIT_MAX    = 60;
    private const int STATE_RATE_LIMIT_WINDOW = HOUR_IN_SECONDS;

    // GET /scenarios has its own bucket — keeps repeated client-side
    // refresh from eating into the state-write budget.
    private const int FETCH_RATE_LIMIT_MAX    = 120;
    private const int FETCH_RATE_LIMIT_WINDOW = HOUR_IN_SECONDS;

    #[\Override]
    public function registerRoutes(): void
    {
        $tourIdArg = [
            'required'          => true,
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'validate_callback' => self::isKnownTour(...),
        ];

        register_rest_route($this->namespace, '/scenarios', [
            'methods'             => 'GET',
            'callback'            => [$this, 'getScenarios'],
            'permission_callback' => [$this, 'checkLoggedInWithNonce'],
        ]);

        register_rest_route($this->namespace, '/complete', [
            'methods'             => 'POST',
            'callback'            => [$this, 'completeTour'],
            'permission_callback' => [$this, 'checkLoggedInWithNonce'],
            'args'                => ['tourId' => $tourIdArg],
        ]);

        register_rest_route($this->namespace, '/dismiss', [
            'methods'             => 'POST',
            'callback'            => [$this, 'dismissTour'],
            'permission_callback' => [$this, 'checkLoggedInWithNonce'],
            'args'                => ['tourId' => $tourIdArg],
        ]);

        register_rest_route($this->namespace, '/reset', [
            'methods'             => 'POST',
            'callback'            => [$this, 'resetTour'],
            'permission_callback' => [$this, 'checkLoggedInWithNonce'],
            'args'                => ['tourId' => $tourIdArg],
        ]);
    }

    /**
     * `tourId` validate_callback: only registered scenario ids, so arbitrary
     * strings can't accumulate in the TourProgress user meta. WordPress
     * validates the raw value (before sanitize_callback), so it may be any
     * type. Scenarios register on init 22; REST callbacks run after that.
     */
    private static function isKnownTour(mixed $value): true|WP_Error
    {
        if (!is_string($value) || $value === '') {
            return new WP_Error('invalid_data', __('Tour ID is required.', 'starwishx'), ['status' => 422]);
        }
        if (!TourCore::instance()->hasScenario($value)) {
            return new WP_Error('invalid_data', __('Unknown tour.', 'starwishx'), ['status' => 422]);
        }
        return true;
    }

    public function getScenarios(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $userId = get_current_user_id();

        $rateLimited = $this->rateLimit(
            'tour_fetch',
            $userId,
            self::FETCH_RATE_LIMIT_MAX,
            self::FETCH_RATE_LIMIT_WINDOW,
            __('Tour data', 'starwishx')
        );
        if ($rateLimited !== null) {
            return $rateLimited;
        }

        return $this->success(['scenarios' => TourCore::instance()->buildScenarioData($userId)]);
    }

    public function completeTour(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->mark(TourProgress::COMPLETED, 'completed', $request);
    }

    public function dismissTour(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->mark(TourProgress::DISMISSED, 'dismissed', $request);
    }

    public function resetTour(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $userId = get_current_user_id();

        $rateLimited = $this->stateRateLimit($userId);
        if ($rateLimited !== null) {
            return $rateLimited;
        }

        $tourId = (string) $request->get_param('tourId');

        return $this->success([
            'completed' => TourProgress::COMPLETED->remove($userId, $tourId),
            'dismissed' => TourProgress::DISMISSED->remove($userId, $tourId),
        ]);
    }

    /**
     * Add the request's tour to one list; the response carries the list
     * under `$key` ({completed: [...]} or {dismissed: [...]}).
     */
    private function mark(TourProgress $list, string $key, WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $userId = get_current_user_id();

        $rateLimited = $this->stateRateLimit($userId);
        if ($rateLimited !== null) {
            return $rateLimited;
        }

        return $this->success([$key => $list->add($userId, (string) $request->get_param('tourId'))]);
    }

    /** complete/dismiss/reset share one bucket. */
    #[\NoDiscard]
    private function stateRateLimit(int $userId): ?WP_Error
    {
        return $this->rateLimit(
            'tour_state',
            $userId,
            self::STATE_RATE_LIMIT_MAX,
            self::STATE_RATE_LIMIT_WINDOW,
            __('Tour changes', 'starwishx')
        );
    }
}
