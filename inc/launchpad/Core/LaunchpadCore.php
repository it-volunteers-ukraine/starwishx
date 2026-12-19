<?php

/**
 * Launchpad user admin panel app
 * Version: 0.7.6
 * Author: DevFrappe
 * Email: dev.frappe@proton.me
 * 
 * License: GPL v2 or later
 * 
 */

// File: inc/launchpad/Core/LaunchpadCore.php

declare(strict_types=1);

namespace Launchpad\Core;

use Launchpad\Api\MainController;
use Launchpad\Api\MediaController;
use Launchpad\Api\OpportunitiesController;
use Launchpad\Api\ProfileController;
use Launchpad\Api\SecurityController;
use Launchpad\Panels\FavoritesPanel;
use Launchpad\Panels\OpportunitiesPanel;
use Launchpad\Panels\ProfilePanel;
use Launchpad\Services\MediaService;
use Launchpad\Services\OpportunitiesService;
use Launchpad\Services\ProfileService;
use Launchpad\Services\SecurityService;
use Launchpad\Services\StatsService;
use Shared\Build\AssetFile;
use Shared\Build\PhoneInputAssets;
use Shared\Policy\MessengerPolicy;
use Shared\Policy\PasswordPolicy;
use Shared\Policy\UsernamePolicy;

final class LaunchpadCore
{
    private static ?self $instance = null;

    /** @var array<string, object> Shared service instances: they live as long as the Core does */
    private readonly array $services;

    public static function instance(
        ?PanelRegistry $registry = null,
        ?StateAggregator $aggregator = null,
        ?AccessController $access = null
    ): self {
        return self::$instance ??= new self(
            $registry ?? new PanelRegistry(),
            $aggregator ?? new StateAggregator(),
            $access ?? new AccessController()
        );
    }

    public static function reset(): void
    {
        self::$instance = null;
    }

    private function __construct(
        private readonly PanelRegistry $registry,
        private readonly StateAggregator $stateAggregator,
        private readonly AccessController $accessController,
    ) {
        // Favorites is an independent module — share its instance
        $favorites = \favorites()->service();

        $this->services = [
            'favorites'     => $favorites,
            'profile'       => new ProfileService(),
            'opportunities' => new OpportunitiesService(),
            'security'      => new SecurityService(),
            'stats'         => new StatsService($favorites),
            'media'         => new MediaService(),
        ];

        $this->bootstrap();
    }

    private function bootstrap(): void
    {
        // Access control
        add_action('init', [$this->accessController, 'init']);

        // Assets
        add_action('wp_enqueue_scripts', [$this, 'enqueueAssets']);

        // REST API - Using the new controller structure
        add_action('rest_api_init', [$this, 'registerRestRoutes']);

        // Register the filter to intercept Gateway redirects
        add_filter('gateway_auth_redirect_url', [$this, 'handleGatewayRedirect'], 10, 2);

        // Panel registration hook
        add_action('init', function (): void {
            do_action('launchpad_register_panels', $this->registry);
        }, 20);

        // Register default panels
        add_action('launchpad_register_panels', [$this, 'registerDefaultPanels'], 5);

        // Cron job for orphan cleanup
        add_action('launchpad_daily_cleanup', [$this->services['media'], 'cleanupOrphans']);
        if (!wp_next_scheduled('launchpad_daily_cleanup')) {
            wp_schedule_event(time(), 'daily', 'launchpad_daily_cleanup');
        }

        // Keep wp_opportunity_details in sync with wp_posts. Runs on hard
        // delete (not trash) to match the table's "source of truth" role
        // for active opportunities.
        add_action('delete_post', [$this->services['opportunities'], 'cleanupDetails']);

        // Same rationale for the country junction — no FK cascade, so
        // we have to clean up junction rows ourselves on hard delete.
        add_action('delete_post', [$this->services['opportunities'], 'cleanupCountries']);

        // Notify contributors when an editor changes their opportunity's status.
        // OpportunitiesService classifies the transition and fires narrow domain
        // events; NotificationsCore subscribes to those.
        add_action('transition_post_status', [$this->services['opportunities'], 'handleStatusTransition'], 10, 3);
    }

    /**
     * Register default panels using SHARED services from the $services array.
     */
    public function registerDefaultPanels(PanelRegistry $registry): void
    {
        $registry->register('opportunities', new OpportunitiesPanel($this->services['opportunities'], $this->services['profile']), 10);
        $registry->register('favorites',     new FavoritesPanel($this->services['favorites']), 20);
        $registry->register('profile',       new ProfilePanel($this->services['profile']), 30);
        // Not shown yet: new StatsPanel($this->services['stats'])
    }

    /**
     * Bootstrap the API Controllers.
     * Register REST API controllers using SHARED services
     */
    public function registerRestRoutes(): void
    {
        // Favorites and Comments register their own controllers.
        $controllers = [
            // Handles the generic /state endpoint, hence the registry
            new MainController($this->registry),
            // Domain specific controllers handle their own CRUD logic
            new ProfileController($this->services['profile']),
            new OpportunitiesController($this->services['opportunities'], $this->services['profile']),
            new SecurityController($this->services['security']),
            new MediaController($this->services['media'], $this->services['profile']),
        ];

        foreach ($controllers as $controller) {
            $controller->registerRoutes();
        }
    }

    /**
     * Intercepts the Gateway redirect and sends users to Launchpad if eligible.
     */
    public function handleGatewayRedirect(string $url, \WP_User $user): string
    {
        // Use the AccessController we already have to decide
        if ($this->accessController->shouldUseLaunchpad($user->ID)) {
            return home_url('/launchpad/');
        }

        return $url;
    }

    public function getState(int $userId, string $activePanelId): array
    {
        return $this->stateAggregator->aggregate(
            $this->registry->getAll(),
            $userId,
            $activePanelId
        );
    }

    public function registry(): PanelRegistry
    {
        return $this->registry;
    }

    public function accessController(): AccessController
    {
        return $this->accessController;
    }

    public function enqueueAssets(): void
    {
        // Main Dashboard App
        if (is_page('launchpad') && is_user_logged_in()) {

            // The profile's phone field widget.
            PhoneInputAssets::enqueue();

            $asset = AssetFile::read('assets/js/launchpad-store.module.js', ['@wordpress/interactivity']);

            wp_enqueue_script_module(
                '@starwishx/launchpad',
                $asset['url'],
                $asset['dependencies'],
                $asset['version']
            );

            // Infrastructure config — static per request, no routing knowledge needed.
            // wp_interactivity_state() merges on repeated calls: the template will add
            // application state (panels, active panel) on top of this in a second call.
            wp_interactivity_state('launchpad', [
                'launchpadSettings' => [
                    'nonce'               => wp_create_nonce('wp_rest'),
                    'restUrl'             => rest_url('launchpad/v1/'),
                    'userId'              => get_current_user_id(),
                    'loginUrl'            => wp_login_url(home_url('/launchpad/')),
                    'generatePasswordUrl' => rest_url('gateway/v1/password/generate'),
                    'passwordPolicy'      => PasswordPolicy::getClientRules(),
                    'usernamePolicy'      => UsernamePolicy::getClientRules(),
                    'messengerPolicy'     => MessengerPolicy::getClientRules(),
                    'phoneConfig'         => [
                        'initialCountry'   => 'ua',
                        'countryOrder'     => ['ua', 'pl', 'de', 'us', 'gb'],
                        'excludeCountries' => ['ru'],
                    ],
                    'homeUrl'             => home_url('/'),
                    'messages'            => [
                        'invalidPhone'     => __('Please enter a valid phone number.', 'starwishx'),
                        'requiredFields'   => __('Please fill in all fields.', 'starwishx'),
                        'passwordRequired' => __('Please enter your password.', 'starwishx'),
                    ],
                ],
            ]);
        }

        // Single Opportunity/Project post — Frontend Store. For guests too:
        // it opens the "log in first" popup.
        if (is_singular(['opportunity', 'project'])) {
            $this->enqueueFrontendStore(get_current_user_id());
        }
    }

    /**
     * Public accessor for Services (Service Locator pattern)
     * Used by templates/partials where DI is not possible.
     */
    public function getService(string $id): ?object
    {
        return $this->services[$id] ?? null;
    }

    /**
     * Enqueue Isolated Frontend Store
     */
    private function enqueueFrontendStore(int $userId): void
    {
        // 1. Register Script
        $asset = AssetFile::read('assets/js/single-opportunity-store.module.js', ['@wordpress/interactivity']);

        wp_enqueue_script_module(
            '@starwishx/frontend-opportunities',
            $asset['url'],
            // The favorites store is a runtime dependency (store("favorites")), not an import.
            [...$asset['dependencies'], '@starwishx/favorites'],
            $asset['version']
        );

        // 2. Hydrate (favorites state is now handled by FavoritesCore)
        wp_interactivity_state('starwishx/opportunities', [
            'isUserLoggedIn' => $userId > 0,
            'canFavorite'    => get_post_status() === 'publish',
            'isFavorite'     => $userId > 0 && \favorites()->isUserFavorite((int) get_the_ID()),
        ]);
    }
}
