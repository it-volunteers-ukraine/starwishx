<?php
// File: inc/launchpad/Api/OpportunitiesController.php

declare(strict_types=1);

namespace Launchpad\Api;

use Launchpad\Enums\OpportunityStatus;
use Launchpad\Services\OpportunitiesService;
use Launchpad\Services\ProfileService;
use Shared\Sanitize\InputSanitizer;
use Shared\Validation\RestArg;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * REST controller for Opportunity entities.
 *
 * Architecture:
 * - Inherits from AbstractPostingController for standard Namespace/Auth.
 * - Uses OpportunitiesService for business logic (Persistence/Queries).
 */
final class OpportunitiesController extends AbstractPostingController
{
    private const int WRITE_RATE_LIMIT_MAX     = 30;
    private const int WRITE_RATE_LIMIT_WINDOW  = HOUR_IN_SECONDS;
    private const int SEARCH_RATE_LIMIT_MAX    = 60;
    private const int SEARCH_RATE_LIMIT_WINDOW = MINUTE_IN_SECONDS;

    private const int PER_PAGE_MAX             = 50;
    // A shorter location search is a 400; the form waits for this many
    // characters (PLACE_SEARCH_MIN in inc/launchpad/Assets/opportunities/actions.ts).
    private const int SEARCH_MIN_LENGTH        = 2;
    private const int SEARCH_MAX_LENGTH        = 100;
    // Category and beneficiary limits live in OpportunitiesService (the form shows them too).
    private const int SUBCATEGORY_MAX_ITEMS    = 30;
    private const int LOCATIONS_MAX_ITEMS      = 20;
    private const int STATUSES_MAX_ITEMS       = 3;
    private const int LEVELS_MAX_ITEMS         = 4;

    /** HTTP status by the service's error code (the rest: mapServiceError()). */
    private const array ERROR_STATUS = [
        'forbidden'              => 403,
        'invalid_transition'     => 409,
        'incomplete_opportunity' => 422,
        'db_transaction_failed'  => 500,
    ];

    public function __construct(
        private readonly OpportunitiesService $service,
        ProfileService $profileService,
    ) {
        parent::__construct($profileService);
    }

    /**
     * Register REST API routes.
     */
    #[\Override]
    public function registerRoutes(): void
    {
        // Define shared validation/sanitization arguments for Create/Update
        // Note: applicant_name, applicant_mail, applicant_phone are auto-filled from user profile
        $saveArgs = [
            'title'  => [
                'required'          => true,
                'sanitize_callback' => 'sanitize_text_field',
                'validate_callback' => RestArg::stringLength(
                    0,
                    OpportunitiesService::TITLE_MAX_LENGTH,
                    __('Opportunity Title', 'starwishx')
                ),
            ],
            'status' => [
                'required' => false,
                'sanitize_callback' => 'sanitize_key',
                'validate_callback' => OpportunityStatus::isSettable(...),
            ],
            'company'         => [
                'sanitize_callback' => 'sanitize_text_field',
                'validate_callback' => RestArg::string(__('Company', 'starwishx')),
            ],
            // Dates are stored typed (DATE column in wp_opportunity_details).
            // Accept only the HTML5 date-input wire format (Y-m-d) and reject
            // at the boundary — historical rows may carry Ymd/d-m-Y shapes,
            // but any NEW write goes through this validator.
            'date_starts'     => [
                'sanitize_callback' => 'sanitize_text_field',
                'validate_callback' => RestArg::datePattern(__('Start date', 'starwishx')),
            ],
            'date_ends'       => [
                'sanitize_callback' => 'sanitize_text_field',
                'validate_callback' => RestArg::datePattern(__('End date', 'starwishx')),
            ],
            'category'        => [
                'type'              => 'array',
                'items'             => ['type' => 'integer'],
                'validate_callback' => RestArg::arrayMaxItems(
                    OpportunitiesService::CATEGORY_MAX_ITEMS,
                    __('Categories', 'starwishx')
                ),
            ],
            'subcategory'     => [
                'type'              => 'array',
                'items'             => ['type' => 'integer'],
                'validate_callback' => RestArg::arrayMaxItems(
                    self::SUBCATEGORY_MAX_ITEMS,
                    __('Subcategories', 'starwishx')
                ),
            ],
            'country'         => [
                'sanitize_callback' => 'absint',
                // '' is the form's "none"
                'validate_callback' => static fn(mixed $value): bool => $value === '' || is_numeric($value),
            ],
            'locations' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'code' => [
                            'type' => 'string',
                            'required' => true,
                            'sanitize_callback' => 'sanitize_text_field',
                        ],
                        // We allow name/level to pass through for UI convenience,
                        // but Service ignores them for DB insert.
                        'name' => ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
                    ]
                ],
                'validate_callback' => RestArg::arrayMaxItems(
                    self::LOCATIONS_MAX_ITEMS,
                    __('Locations', 'starwishx')
                ),
            ],
            'city'            => ['sanitize_callback' => 'sanitize_text_field'],
            'sourcelink'      => [
                'sanitize_callback' => [InputSanitizer::class, 'sanitizeUrl'],
                'validate_callback' => RestArg::string(__('Link', 'starwishx')),
            ],
            'beneficiaries'   => [
                'type'              => 'array',
                'items'             => ['type' => 'integer'],
                'validate_callback' => RestArg::arrayMaxItems(
                    OpportunitiesService::BENEFICIARIES_MAX_ITEMS,
                    __('Beneficiaries', 'starwishx')
                ),
            ],
            'description'     => [
                'required'          => true,
                'sanitize_callback' => 'sanitize_textarea_field',
                'validate_callback' => RestArg::stringLength(
                    1,
                    OpportunitiesService::DESCRIPTION_MAX_LENGTH,
                    __('Description', 'starwishx')
                ),
            ],
            'requirements'    => [
                'sanitize_callback' => 'sanitize_textarea_field',
                'validate_callback' => RestArg::stringLength(
                    0,
                    OpportunitiesService::REQUIREMENTS_MAX_LENGTH,
                    __('Requirements', 'starwishx')
                ),
            ],
            'details'         => [
                'sanitize_callback' => 'sanitize_textarea_field',
                'validate_callback' => RestArg::stringLength(
                    0,
                    OpportunitiesService::DETAILS_MAX_LENGTH,
                    __('Details', 'starwishx')
                ),
            ],
            'document_id'    => [
                'required'          => false,
                'sanitize_callback' => 'absint',
                'validate_callback' => static fn(mixed $value): bool => is_numeric($value),
            ],
            'application_form' => [
                'required'          => false,
                'sanitize_callback' => [InputSanitizer::class, 'sanitizeUrl'],
                'validate_callback' => RestArg::string(__('Application Form URL', 'starwishx')),
            ],
        ];

        // 1. COLLECTION: GET /opportunities (List)
        register_rest_route($this->namespace, '/opportunities', [
            'methods'             => 'GET',
            'callback'            => [$this, 'getOpportunities'],
            'permission_callback' => [$this, 'checkLoggedInWithNonce'],
            'args'                => [
                'page'     => [
                    'default'           => 1,
                    'sanitize_callback' => 'absint',
                ],
                'per_page' => [
                    'default'           => OpportunitiesService::ITEMS_PER_PAGE,
                    'sanitize_callback' => 'absint',
                    'validate_callback' => RestArg::intRange(
                        1,
                        self::PER_PAGE_MAX,
                        __('Items per page', 'starwishx')
                    ),
                ],
                // Accept statuses as an array
                'statuses' => [
                    'type'              => 'array',
                    'items'             => ['type' => 'string'],
                    'sanitize_callback' => static fn(mixed $value): array => array_map(sanitize_key(...), (array) $value),
                    // Absent means every status. Present, each must be one:
                    // an unknown value used to turn into WordPress's
                    // publish-only default.
                    'validate_callback' => static function (mixed $value): true|WP_Error {
                        $label = __('Statuses filter', 'starwishx');
                        $check = RestArg::arrayMaxItems(self::STATUSES_MAX_ITEMS, $label)($value);
                        if ($check !== true) {
                            return $check;
                        }
                        return OpportunityStatus::isList($value)
                            ? true
                            : new WP_Error(
                                'invalid_status',
                                sprintf(
                                    /* translators: %s: name of the field that received an invalid value */
                                    __('%s: unknown status.', 'starwishx'),
                                    $label
                                ),
                                ['status' => 422]
                            );
                    },
                ],
            ],
        ]);

        // 2. CREATE: POST /opportunities
        register_rest_route($this->namespace, '/opportunities', [
            'methods'             => 'POST',
            'callback'            => [$this, 'saveOpportunity'],
            'permission_callback' => [$this, 'checkCanPostWithNonce'],
            'args'                => $saveArgs,
        ]);

        // 3. RESOURCE: GET/PUT /opportunities/{id}
        register_rest_route($this->namespace, '/opportunities/(?P<id>\d+)', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'getSingle'],
                'permission_callback' => [$this, 'checkPostOwnerWithNonce'],
            ],
            [
                'methods'             => 'PUT',
                'callback'            => [$this, 'saveOpportunity'],
                'permission_callback' => [$this, 'checkOwnsAndCanPostWithNonce'],
                'args'                => $saveArgs,
            ],
        ]);

        // 4. ACTION: POST /opportunities/{id}/status
        register_rest_route($this->namespace, '/opportunities/(?P<id>\d+)/status', [
            'methods'             => 'POST',
            'callback'            => [$this, 'handleStatusChange'],
            'permission_callback' => [$this, 'checkOwnsAndCanPostWithNonce'],
            'args'                => [
                'status' => [
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_key',
                    'validate_callback' => OpportunityStatus::isSettable(...),
                ],
            ],
        ]);

        // Locations Search Endpoint
        register_rest_route($this->namespace, '/opportunities/locations', [
            'methods'             => 'GET',
            'callback'            => [$this, 'searchLocations'],
            'permission_callback' => [$this, 'checkLoggedInWithNonce'],
            'args'                => [
                'search' => [
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                    'validate_callback' => RestArg::stringLength(
                        self::SEARCH_MIN_LENGTH,
                        self::SEARCH_MAX_LENGTH,
                        __('Search term', 'starwishx')
                    ),
                ],
                'levels' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                    'default' => [],
                    'validate_callback' => RestArg::arrayMaxItems(
                        self::LEVELS_MAX_ITEMS,
                        __('Levels filter', 'starwishx')
                    ),
                ],
            ],
        ]);
    }

    public function searchLocations(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $rateLimited = $this->applySearchRateLimit(get_current_user_id());
        if ($rateLimited !== null) {
            return $rateLimited;
        }

        return $this->success($this->service->searchKatottg(
            $request->get_param('search'),
            $request->get_param('levels') ?: []
        ));
    }

    /**
     * Handles specialized status changes.
     */
    public function handleStatusChange(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $rateLimited = $this->applyWriteRateLimit(get_current_user_id());
        if ($rateLimited !== null) {
            return $rateLimited;
        }

        $result = $this->service->updateStatus(
            get_current_user_id(),
            $this->routeId($request),
            $request->get_param('status')
        );

        if (is_wp_error($result)) {
            return $this->mapServiceError($result, self::ERROR_STATUS);
        }

        return $this->success([
            'success' => true,
            'message' => __('Status updated.', 'starwishx'),
        ]);
    }

    /**
     * GET Handler: Retrieves a paginated list of opportunities for the current user.
     */
    public function getOpportunities(WP_REST_Request $request): WP_REST_Response
    {
        $page    = max(1, (int) $request->get_param('page'));
        $perPage = (int) $request->get_param('per_page');

        $list = $this->service->getUserOpportunities(
            get_current_user_id(),
            ['statuses' => $request->get_param('statuses') ?: []],
            $perPage,
            ($page - 1) * $perPage
        );

        return $this->success([
            ...$list,
            'page'        => $page,
            'total_pages' => (int) ceil($list['total'] / $perPage),
        ]);
    }

    /**
     * GET Handler: Retrieves a single opportunity.
     * This is what is called when you click "Edit" on the frontend.
     */
    public function getSingle(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $data = $this->service->getSingleOpportunity(get_current_user_id(), $this->routeId($request));

        if ($data === null) {
            return $this->error(__('Opportunity not found.', 'starwishx'), 404);
        }

        return $this->success($data);
    }

    /**
     * POST/PUT Handler: Creates or updates an opportunity.
     * Unified callback logic but with strictly controlled ID source.
     */
    public function saveOpportunity(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $rateLimited = $this->applyWriteRateLimit(get_current_user_id());
        if ($rateLimited !== null) {
            return $rateLimited;
        }

        // SECURITY: the id comes from the URL only, so a create (POST, no id
        // in its route) stays one, whatever `id` its body carries.
        $id = $this->routeId($request) ?: null;

        $params = [
            'title'           => $request->get_param('title'),
            'status'          => $request->get_param('status'),
            // applicant_name, applicant_mail, applicant_phone are auto-filled from user profile in Service
            'company'         => $request->get_param('company'),
            'date_starts'     => $request->get_param('date_starts'),
            'date_ends'       => $request->get_param('date_ends'),
            'category'        => (array) $request->get_param('category'),
            'country'         => $request->get_param('country'),
            'locations'       => (array) $request->get_param('locations'),
            'city'            => $request->get_param('city'),
            'sourcelink'      => $request->get_param('sourcelink'),
            'application_form' => $request->get_param('application_form'),
            'subcategory'     => (array) $request->get_param('subcategory'),
            'beneficiaries'   => (array) $request->get_param('beneficiaries'),
            'description'     => $request->get_param('description'),
            'requirements'    => $request->get_param('requirements'),
            'details'         => $request->get_param('details'),
            'document_id'     => $request->get_param('document_id'),
        ];

        $result = $this->service->saveOpportunity($params, $id);

        if (is_wp_error($result)) {
            return $this->mapServiceError($result, self::ERROR_STATUS);
        }

        return $this->success([
            'id'      => $result,
            'message' => $id ? __('Updated successfully', 'starwishx') : __('Created successfully', 'starwishx'),
        ]);
    }

    /**
     * Composite: ownership of {id} + checkCanPostWithNonce.
     *
     * Applied to PUT and /status endpoints — both target a specific
     * opportunity. A non-owner's request fails here, at the routing layer,
     * before any service code or audit/log hooks run; the service checks the
     * owner again.
     */
    public function checkOwnsAndCanPostWithNonce(WP_REST_Request $request): bool|WP_Error
    {
        if (!$this->checkPostOwner($request)) {
            return false;
        }

        return $this->checkCanPostWithNonce($request);
    }

    /**
     * Per-user write rate limit — shared bucket across create, update, status.
     *
     * Returns a mapped WP_Error (HTTP 429) when the limit is exceeded; null
     * otherwise. Every attempt counts — same pattern as ContactController.
     */
    private function applyWriteRateLimit(int $userId): ?WP_Error
    {
        return $this->rateLimit(
            'opportunity_write',
            $userId,
            self::WRITE_RATE_LIMIT_MAX,
            self::WRITE_RATE_LIMIT_WINDOW,
            __('Opportunity changes', 'starwishx')
        );
    }

    /**
     * Per-user search rate limit — autocomplete bucket (separate from writes).
     *
     * Higher ceiling because typing-driven UI legitimately fires many requests
     * per minute, but capped to discourage scraping the KATOTTG dictionary.
     */
    private function applySearchRateLimit(int $userId): ?WP_Error
    {
        return $this->rateLimit(
            'opportunity_search',
            $userId,
            self::SEARCH_RATE_LIMIT_MAX,
            self::SEARCH_RATE_LIMIT_WINDOW,
            __('Location search', 'starwishx')
        );
    }
}
