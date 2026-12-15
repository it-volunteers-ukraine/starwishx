<?php

/**
 * Template Name: Launchpad Page
 *
 * Core User Workspace & Management Interface.
 * 
 * This template acts as the entry point for the Launchpad module.
 * It handles SSR hydration for the Interactivity API and ensures
 * a flicker-free initial load (FOUC prevention).
 * 
 * File: templates\page-launchpad.php
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

// 1. ENVIRONMENT CHECK
if (!function_exists('launchpad')) {
    require_once get_template_directory() . '/inc/launchpad/helpers.php';
}

// 2. AUTHENTICATION GUARD
if (!is_user_logged_in()) {
    // Safety: Redirect unauthorized users back to login with a return-to parameter
    wp_safe_redirect(wp_login_url(get_permalink()));
    exit;
}

// 3. INITIALIZATION & REGISTRY
$launchpad     = \launchpad();
$registry      = $launchpad->registry();
$all_panels    = $registry->getAll();

// Get active panel from URL, fallback to default 'profile'
$current_panel_id = isset($_GET['panel']) ? sanitize_key($_GET['panel']) : 'opportunities';

// Validate requested panel exists, fallback if necessary
if (!$registry->has($current_panel_id)) {
    $current_panel_id = 'profile';
}

// 4. STATE HYDRATION (SSR)
$user_id = get_current_user_id();

/**
 * Build the authoritative state.
 * getState() handles:
 * - Current User data
 * - Panel definitions and initial data
 * - Visibility mapping (panelMap)
 */
$state = $launchpad->getState($user_id, $current_panel_id);

// Application state (panels, routing). Infrastructure config (launchpadSettings)
// is already hydrated by LaunchpadCore::enqueueAssets() — wp_interactivity_state() merges.
wp_interactivity_state('launchpad', $state);

// 5. HEAD INJECTION (FOUC SHIELD)
/**
 * To prevent 'Flash of Unhydrated Content', we inject an immediate style.
 * This ensures panels marked as 'hidden' via PHP are hidden by the browser 
 * BEFORE the JavaScript store initializes.
 */
add_action('wp_head', static function (): void {
?>
    <style id="launchpad-fouc-shield">
        /* Authoritative Hiding */
        .launchpad-panel-wrapper[hidden],
        .launchpad-sidebar [hidden] {
            display: none !important;
        }
    </style>
<?php
}, 1);

get_header();
?>
<?php
sw_breadcrumbs();
?>
<main
    id="primary"
    class="site-main launchpad-container"
    data-wp-interactive="launchpad">

    <div class="container launchpad-layout">

        <!-- Sidebar Navigation -->
        <aside class="launchpad-sidebar">
            <?php // Each tab has its own URL (?panel=): a navigation, not an ARIA tablist. ?>
            <nav class="launchpad-tabs" aria-label="<?php esc_attr_e('Launchpad', 'starwishx'); ?>">
                <?php foreach ($all_panels as $id => $panel) :
                    /** @var \Launchpad\Contracts\PanelInterface $panel */
                    $stateKey = $panel->getStateKey();
                ?>

                    <button
                        type="button"
                        class="launchpad-tab"
                        aria-current="<?php echo ($id === $current_panel_id) ? 'true' : 'false'; ?>"
                        data-wp-bind--aria-current="state.<?php echo $stateKey; ?>"
                        data-panel-id="<?php echo esc_attr($id); ?>"
                        data-wp-on--click="actions.switchPanel"
                        data-wp-class--active="state.<?php echo $stateKey; ?>">
                        <span class="launchpad-tab__icon">
                            <?= sw_svg($panel->getIcon(), 16) ?>
                        </span>
                        <span class="tab-text"><?php echo esc_html($panel->getLabel()); ?></span>
                        <?php if ($id === 'chat') :
                            $unread_count = chat()->activityService()->getUnreadCount($user_id);
                            $badge_text   = $unread_count > 99 ? '99+' : ($unread_count > 0 ? (string) $unread_count : '');
                        ?>
                            <span class="launchpad-tab__badge"
                                data-wp-interactive="chat"
                                data-wp-text="state.badgeText"
                                data-wp-bind--hidden="!state.hasUnread"
                                <?= $unread_count === 0 ? 'hidden' : '' ?>><?= esc_html($badge_text) ?></span>
                        <?php endif; ?>
                    </button>
                <?php endforeach; ?>
            </nav>
        </aside>

        <!-- Main Workspace Area -->
        <div class="launchpad-main">
            <div class="launchpad-panels panel-content">

                <?php foreach ($all_panels as $id => $panel) :
                    /** @var \Launchpad\Contracts\PanelInterface $panel */
                    $stateKey = $panel->getStateKey();
                    $isHidden = ($id !== $current_panel_id);
                ?>
                    <div
                        class="launchpad-panel-wrapper"
                        id="panel-<?php echo esc_attr($id); ?>"
                        <?php echo $isHidden ? 'hidden' : ''; ?>
                        data-wp-bind--hidden="!state.<?php echo $stateKey; ?>">

                        <?php
                        /**
                         * Logic Check: 
                         * The render() method should handle its own internal 
                         * sub-view visibility (e.g., list vs edit).
                         */
                        echo $panel->render();
                        ?>
                    </div>
                <?php endforeach; ?>

            </div>
        </div>

    </div>
</main>

<?php
get_footer();
