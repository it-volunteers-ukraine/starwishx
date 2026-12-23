<?php
// File: inc/shared/Core/AbstractApiController.php
declare(strict_types=1);

namespace Shared\Core;

use Shared\Policy\RateLimitPolicy;
use WP_REST_Controller;
use WP_REST_Response;
use WP_Error;
use WP_REST_Request;

/**
 * Base class for REST API controllers.
 *
 * Provides common functionality for authentication, response formatting,
 * and namespace management.
 *
 * ## Error-shape contract
 *
 * The client splits errors into two UI surfaces: inline (next to a field)
 * and banner (panel header / popup). To route an error to the inline
 * surface, responses MUST carry `data.field_errors` as a `{field => message}`
 * map; anything else falls through to the banner via the top-level `message`.
 *
 *  - Services signal field-level failure with
 *    `new WP_Error('invalid_data', ..., ['field_errors' => [...]])` — JS
 *    reads `error.data.field_errors` and maps each entry to the matching
 *    `.exclamation-circle__error` slot.
 *  - WordPress's built-in `rest_invalid_param` error (emitted when a
 *    `validate_callback` returns a `WP_Error`) uses a different shape:
 *    `data.params[field]` with a generic top-level message. The
 *    `reshapeInvalidParamError()` filter normalizes that into the same
 *    `field_errors` contract so arg-level validators get the same inline
 *    routing for free, without each controller re-translating the error.
 *  - System-scoped failures (auth, rate-limit, not found, network) carry
 *    only a top-level `message` and are rendered in the panel banner.
 */
abstract class AbstractApiController extends WP_REST_Controller
{
    /**
     * Every child must define its own namespace (e.g., 'launchpad/v1').
     * Untyped, as in WP_REST_Controller: a redeclared property can't add a type.
     */
    #[\Override]
    protected $namespace;

    /**
     * Register the global filter that normalises WordPress's
     * `rest_invalid_param` error into our `field_errors` contract.
     *
     * Called from `inc/shared/setup.php` on `rest_api_init`. Idempotent: it
     * asks WordPress whether the filter is there rather than remembering in
     * a static flag, which would go stale when the hooks are reset (the WP
     * test suite restores them after every test).
     */
    public static function bootErrorShapeFilter(): void
    {
        if (has_filter('rest_request_after_callbacks', [self::class, 'reshapeInvalidParamError'])) {
            return;
        }

        add_filter(
            'rest_request_after_callbacks',
            [self::class, 'reshapeInvalidParamError'],
            10,
            3
        );
    }

    /**
     * Normalise WP core's `rest_invalid_param` into the `invalid_data` /
     * `field_errors` shape the Launchpad UI already understands.
     *
     * Scope: only rewrites responses from callbacks whose controller is an
     * instance of this base class, so third-party REST routes are untouched.
     *
     * WP core emits, for a failing `validate_callback`:
     *   code:    rest_invalid_param
     *   message: "Invalid parameter(s): description"
     *   data:    [ status => 400, params => [field => i18n message], details => [...] ]
     *
     * After this filter, the client sees:
     *   code:    invalid_data
     *   message: "Please correct the highlighted fields." (fallback banner only)
     *   data:    [ status => 422, field_errors => [field => i18n message] ]
     *
     * The JS fetch helper reads `data.field_errors` and routes each entry to
     * the matching inline error slot; the banner message is suppressed when
     * any inline error is present (see `profile/actions.js::save()`).
     *
     * @param mixed            $response WP_REST_Response, WP_Error, or raw result
     * @param array            $handler  The matched route handler (callback + args)
     * @param WP_REST_Request  $request  The current request
     * @return mixed Possibly-rewritten response
     */
    public static function reshapeInvalidParamError(mixed $response, array $handler, WP_REST_Request $request): mixed
    {
        if (!is_wp_error($response)) {
            return $response;
        }
        if ($response->get_error_code() !== 'rest_invalid_param') {
            return $response;
        }

        // Scope to our controllers — identified by the handler's callback
        // receiver. Keeps the filter from rewriting errors emitted by
        // unrelated plugins that happen to share this hook.
        $callback = $handler['callback'] ?? null;
        $controller = is_array($callback) ? ($callback[0] ?? null) : null;
        if (!($controller instanceof self)) {
            return $response;
        }

        $data = $response->get_error_data() ?? [];
        $params = is_array($data['params'] ?? null) ? $data['params'] : [];

        // Drop WP-internal keys so they can't leak into field_errors or
        // shadow the renamed payload on the client.
        unset($data['params'], $data['details']);

        if (!empty($params)) {
            $data['field_errors'] = $params;
        }
        $data['status'] = 422;

        return new WP_Error(
            'invalid_data',
            __('Please correct the highlighted fields.', 'starwishx'),
            $data
        );
    }

    /**
     * Register REST API routes.
     * Must be implemented by subclasses.
     */
    abstract public function registerRoutes(): void;

    /**
     * Shared Guard: Is Logged In
     *
     * Returns WP_Error (not bare false) for unambiguous HTTP response.
     */
    public function checkLoggedIn(WP_REST_Request $request): bool|WP_Error
    {
        if (!is_user_logged_in()) {
            return new WP_Error(
                'not_authenticated',
                __('You must be logged in to access this resource.', 'starwishx'),
                ['status' => 401]
            );
        }

        return true;
    }

    /**
     * Shared Guard: Is Logged Out
     *
     * Returns WP_Error (not bare false) for unambiguous HTTP response.
     *
     * NOTE: WordPress requires BOTH auth cookie AND valid nonce to report a
     * user as logged-in in REST context. A request with cookies but no nonce
     * (e.g., Postman) is seen as logged-out here — this is a WordPress
     * constraint, not fixed in this guard. The correct fix for that gap is
     * to compose this guard with checkRestNonce() in the permission callback.
     */
    public function checkLoggedOut(WP_REST_Request $request): bool|WP_Error
    {
        if (is_user_logged_in()) {
            return new WP_Error(
                'already_authenticated',
                __('You are already logged in.', 'starwishx'),
                ['status' => 403]
            );
        }

        return true;
    }

    /**
     * Shared Guard: Require a valid wp_rest nonce
     *
     * WordPress core only verifies the nonce for requests that already carry
     * auth cookies (see rest_cookie_check_errors). Anonymous requests bypass
     * nonce validation entirely, which is why Postman can hit a public
     * endpoint without any token. This guard closes that gap by verifying
     * the wp_rest nonce regardless of auth state, binding the request to a
     * prior page load where the nonce was hydrated into the client.
     *
     * Uses the same error code as WP core (rest_cookie_invalid_nonce) so the
     * client retry flow in gateway utils.js recovers automatically when a
     * legitimate user's nonce has rolled over.
     */
    public function checkRestNonce(WP_REST_Request $request): bool|WP_Error
    {
        $nonce = $request->get_header('X-WP-Nonce');
        if (!$nonce) {
            $nonce = (string) $request->get_param('_wpnonce');
        }

        if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
            return new WP_Error(
                'rest_cookie_invalid_nonce',
                __('Cookie check failed.', 'starwishx'),
                ['status' => 403]
            );
        }

        return true;
    }

    /**
     * Shared Guard: Guest + valid wp_rest nonce
     *
     * Convenience composite for public endpoints that must only accept
     * anonymous requests originating from a page that was issued a nonce
     * (login, register, password recovery). Short-circuits on the first
     * failing guard so the caller gets a precise error code.
     */
    public function checkGuestWithNonce(WP_REST_Request $request): bool|WP_Error
    {
        $loggedOut = $this->checkLoggedOut($request);
        if (is_wp_error($loggedOut)) {
            return $loggedOut;
        }

        return $this->checkRestNonce($request);
    }

    /**
     * Shared Guard: Logged-in user + valid wp_rest nonce
     *
     * Binds authenticated requests to a page-load origin. WP core already
     * enforces the nonce for cookie auth (via rest_cookie_check_errors), so
     * this guard is a no-op for the browser path. Its value is closing the
     * non-cookie auth bypass: Application Passwords / JWT / OAuth accept
     * credentials without a nonce, which would let a script with a leaked
     * token reach write endpoints from Postman. Requiring the nonce on top
     * means the attacker must also compromise an interactive browser
     * session — a meaningfully higher bar.
     */
    public function checkLoggedInWithNonce(WP_REST_Request $request): bool|WP_Error
    {
        $loggedIn = $this->checkLoggedIn($request);
        if (is_wp_error($loggedIn)) {
            return $loggedIn;
        }

        return $this->checkRestNonce($request);
    }

    /**
     * Unified success response
     *
     * @param array $data Response data
     * @param int $status HTTP status code
     */
    protected function success(array $data = [], int $status = 200): WP_REST_Response
    {
        return new WP_REST_Response($data, $status);
    }

    /**
     * Convert service WP_Error to proper REST error with HTTP status.
     *
     * Unmapped error codes fall back to 400 (Bad Request). This is intentional:
     * WordPress core functions like wp_insert_user() may return their own error
     * codes (e.g., existing_user_login) which we don't explicitly map. The 400
     * fallback provides reasonable semantics for unexpected validation failures.
     *
     * @param WP_Error $error Error from service layer
     * @param array $custom_map Override/add specific error code mappings
     * @return WP_Error Error with proper HTTP status code in data
     */
    protected function mapServiceError(WP_Error $error, array $custom_map = []): WP_Error
    {
        $code = $error->get_error_code();

        // Default map: only codes that multiple services actually return
        $default_map = [
            'invalid_data'      => 422,
            'not_found'         => 404,
            'rate_limited'      => 429,
            'phone_invalid'     => 422,
            'phone_parse_error' => 422,
            'email_invalid'     => 422,
            'email_dns_failed'  => 422,
        ];

        $status_map = array_merge($default_map, $custom_map);
        $status = $status_map[$code] ?? 400;

        // Merge status into existing data (preserves field_errors, etc.)
        $existing = $error->get_error_data($code);
        $data = is_array($existing) ? $existing : [];
        $data['status'] = $status;
        $error->add_data($data, $code);

        return $error;
    }

    /**
     * Rate limit for one action, with a message that names it.
     *
     * Counts this request against `$action`'s bucket for `$subject` (a user
     * id, or the client IP for public endpoints - ClientIp::resolve()) and
     * returns the 429 to send once `$max` requests landed within `$window`
     * seconds; null while under the limit. The wait in the message is derived
     * from the window (human_time_diff()), so the wording follows any change
     * to it. `mapServiceError()` turns RateLimitPolicy's `rate_limited` code
     * into the 429.
     *
     * #[NoDiscard]: a caller that drops the result never sends the 429, so
     * the limit would count requests but block none.
     *
     * @param string $actionLabel Translated name of the limited action, e.g. "Profile changes".
     */
    #[\NoDiscard]
    protected function rateLimit(
        string $action,
        int|string $subject,
        int $max,
        int $window,
        string $actionLabel
    ): ?WP_Error {
        $key = RateLimitPolicy::key($action, (string) $subject);

        $message = sprintf(
            /* translators: 1: action name (e.g. "Password change"), 2: human-readable wait duration */
            __('%1$s limit reached. Please wait %2$s before trying again.', 'starwishx'),
            $actionLabel,
            human_time_diff(time(), time() + $window)
        );

        $check = RateLimitPolicy::check($key, $max, $window, $message);
        if (is_wp_error($check)) {
            return $this->mapServiceError($check);
        }

        RateLimitPolicy::hit($key, $window);

        return null;
    }

    /**
     * Unified authoritative error response
     *
     * WordPress automatically converts WP_Error into a JSON object:
     * { "code": "...", "message": "...", "data": { "status": ... } }
     */
    protected function error(
        string $message,
        int $status = 400,
        string $code = 'api_error'
    ): WP_Error {
        return new WP_Error($code, $message, ['status' => $status]);
    }
}
