<?php

/**
 * Contact module — Core Singleton
 * Orchestrates: REST endpoint, Interactivity API assets & state, shortcode.
 *
 * Version: 0.7.6
 * Author: DevFrappe
 * Email: dev.frappe@proton.me
 * License: GPL v2 or later
 *
 * File: inc/contact/Core/ContactCore.php
 */

declare(strict_types=1);

namespace Contact\Core;

use Contact\Api\ContactController;
use Contact\Support\SenderPolicy;
use Shared\Build\AssetFile;
use Shared\Build\PhoneInputAssets;
use Shared\Policy\TelegramConfigPolicy;

final class ContactCore
{
    // Field caps: the inputs' maxlength, and where the controller cuts.
    public const int NAME_MAX_LENGTH    = 100;
    public const int EMAIL_MAX_LENGTH   = 254; // RFC 5321 total-length cap
    public const int PHONE_MAX_LENGTH   = 30;  // E.164 + separators/formatting slack
    public const int MESSAGE_MAX_LENGTH = 500;

    /**
     * When true, successful per-channel deliveries are recorded at debug level.
     * Failures and skipped-config events always log regardless of this flag.
     * The Logger also gates debug output behind WP_DEBUG, so this is the
     * narrower of the two switches.
     */
    public const bool LOG_SUCCESSFUL_DELIVERY = true;

    /** The page templates that render the contact section (template-parts/contact-section.php). */
    private const array FORM_TEMPLATES = ['front-page.php', 'templates/page-contact.php'];

    private static ?self $instance = null;
    private bool $assetsLoaded     = false;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    private function __construct()
    {
        add_action('rest_api_init', [$this, 'registerRestRoutes']);
        add_action('wp_enqueue_scripts', [$this, 'enqueueAssets']);
        add_shortcode('starwish_contact', [$this, 'renderShortcode']);

        $this->registerAcfValidators();
    }

    /**
     * Validate Telegram credentials at ACF save time so admins get immediate
     * feedback on bad formats. Empty values are allowed — the channel falls
     * back to "not configured" at dispatch and the dispatcher logs it.
     */
    private function registerAcfValidators(): void
    {
        // tg_bot_token — group_6a0199cd6b786 field_6a0199cd43e7d
        add_filter('acf/validate_value/key=field_6a0199cd43e7d', static function (mixed $valid, mixed $value): mixed {
            if ($valid !== true || $value === '' || $value === null) {
                return $valid;
            }
            $result = TelegramConfigPolicy::validateToken((string) $value);
            return is_wp_error($result) ? $result->get_error_message() : true;
        }, 10, 2);

        // tg_chat_id — group_6a0199cd6b786 field_6a019c0ea55c1
        add_filter('acf/validate_value/key=field_6a019c0ea55c1', static function (mixed $valid, mixed $value): mixed {
            if ($valid !== true || $value === '' || $value === null) {
                return $valid;
            }
            $result = TelegramConfigPolicy::validateChatId((string) $value);
            return is_wp_error($result) ? $result->get_error_message() : true;
        }, 10, 2);
    }

    /* ---------------------------------------------------------------
       REST
       --------------------------------------------------------------- */

    public function registerRestRoutes(): void
    {
        new ContactController()->registerRoutes();
    }

    /* ---------------------------------------------------------------
       Assets
       --------------------------------------------------------------- */

    /**
     * Enqueue in <head> on the templates that show the form (hook:
     * wp_enqueue_scripts). Anywhere else the section loads them itself, late
     * (template-parts/contact-section.php), as the shortcode does.
     */
    public function enqueueAssets(): void
    {
        if (is_front_page() || is_page_template(self::FORM_TEMPLATES)) {
            $this->loadAssets();
        }
    }

    /**
     * Register & enqueue the Interactivity module + state. The module loads
     * the phone widget itself, once the visitor is near the form.
     * Idempotent — safe to call more than once (template part, shortcode).
     */
    public function loadAssets(): void
    {
        if ($this->assetsLoaded) {
            return;
        }

        $this->assetsLoaded = true;

        $asset = AssetFile::read('assets/js/contact-store.module.js', ['@wordpress/interactivity']);
        wp_register_script_module(
            '@starwishx/contact',
            $asset['url'],
            $asset['dependencies'],
            $asset['version']
        );
        wp_enqueue_script_module('@starwishx/contact');

        $this->hydrateState();
    }

    /**
     * Hydrate Interactivity API state with infrastructure config & i18n
     * (inc/contact/Assets/types.ts: ContactServerState).
     */
    private function hydrateState(): void
    {
        wp_interactivity_state('contact', [
            'config' => [
                'nonce'     => wp_create_nonce('wp_rest'),
                'restUrl'   => rest_url('contact/v1/'),
                'charLimit' => self::MESSAGE_MAX_LENGTH,
                'excludedPhoneCountries' => SenderPolicy::EXCLUDED_PHONE_COUNTRIES,
                'phoneWidget' => PhoneInputAssets::urls(),
                'messages'  => [
                    'required'     => __('Please fill in this field', 'starwishx'),
                    'invalidEmail' => __('Invalid email address', 'starwishx'),
                    'invalidPhone' => __('Invalid phone number', 'starwishx'),
                    'successTitle' => __('Thank you!', 'starwishx'),
                    'successText'  => __('Your message has been sent successfully.', 'starwishx'),
                    'errorText'    => __('Something went wrong. Please try again later.', 'starwishx'),
                ],
            ],
            'fields' => [
                'name'    => '',
                'phone'   => '',
                'email'   => '',
                'message' => '',
            ],
            'errors' => [
                'name'    => null,
                'phone'   => null,
                'email'   => null,
                'message' => null,
            ],
            'isSubmitting' => false,
            'showSuccess'  => false,
            'serverError'  => null,
        ]);
    }

    /* ---------------------------------------------------------------
       Shortcode  [starwish_contact]
       --------------------------------------------------------------- */

    /**
     * @param array<string, string>|string $atts '' when the shortcode has none.
     */
    public function renderShortcode(array|string $atts): string
    {
        $atts = shortcode_atts([
            'title_small'  => '',
            'title_medium' => '',
            'title_big'    => '',
            'subtitle'     => '',
        ], $atts, 'starwish_contact');

        ob_start();
        get_template_part('template-parts/contact-section', null, $atts);

        return (string) ob_get_clean();
    }
}
