<!doctype html>
<html <?php language_attributes(); ?>>

<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <link rel="profile" href="https://gmpg.org/xfn/11">
    <?php wp_head(); ?>
    <link rel="icon" type="image/png" href="/favicon-96x96.png" sizes="96x96" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <link rel="shortcut icon" href="/favicon.ico" />
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png" />
    <meta name="apple-mobile-web-app-title" content="StarWishX" />
    <link rel="manifest" href="/site.webmanifest" />
</head>

<body <?php body_class(); ?>>
    <?php wp_body_open(); ?>
    <header class="header" data-wp-interactive="menu">
        <div class="container">
            <div class="header-inner">
                <div class="header-left">
                    <div class="header-logo">
                        <?php if (has_custom_logo()) echo get_custom_logo(); ?>
                    </div>
                </div>
                <?php // The burger menu's buttons (src/js/_mobile-menu.ts): one shows at a time. ?>
                <button type="button" class="burger-menu-button" aria-expanded="false" aria-controls="mobile-menu">
                    <span><?php esc_html_e('Menu', 'starwishx'); ?></span>
                    <?php sw_svg_e('icon-burger', 16, class: 'burger-icon'); ?>
                </button>
                <div class="mobile-header-buttons">
                    <?php yourtheme_mobile_search_lang(); ?>
                    <button type="button" class="close-menu-button" aria-label="<?php esc_attr_e('Close menu', 'starwishx'); ?>">
                        <?php sw_svg_e('icon-x', 16, class: 'close-icon'); ?>
                    </button>
                </div>
                <?php // Desktop: the menu, search and languages in one pill. ?>
                <div class="header-center">
                    <div class="menu-container">
                        <nav class="site-head-nav" aria-label="<?php esc_attr_e('Main menu', 'starwishx'); ?>">
                            <?php wp_nav_menu([
                                'theme_location' => 'menu-header',
                                'container'      => '',
                                'walker'         => new \Menu\Walkers\DesktopWalker(),
                                'fallback_cb'    => false,
                                'depth'          => 2,
                            ]); ?>
                        </nav>
                        <div class="header-addons">
                            <?php yourtheme_search_trigger(); ?>
                            <?php get_template_part('template-parts/control-header-translate', null, ['variant' => 'desktop']); ?>
                        </div>
                    </div>
                </div>
                <?php // Login / Cabinet / Logout ?>
                <div class="header-right">
                    <?php get_template_part('template-parts/control-header-auth', null, ['variant' => 'desktop']); ?>
                </div>
                <div id="mobile-menu" class="burger-menu">
                    <nav aria-label="<?php esc_attr_e('Main menu', 'starwishx'); ?>">
                        <?php wp_nav_menu([
                            'theme_location' => 'menu-header',
                            'container'      => '',
                            'menu_class'     => 'mobile-menu-list',
                            'walker'         => new \Menu\Walkers\MobileWalker(),
                            'fallback_cb'    => false,
                            'depth'          => 2,
                        ]); ?>
                    </nav>
                    <?php get_template_part('template-parts/control-header-auth', null, ['variant' => 'mobile']); ?>
                </div>
            </div>
        </div>
        <?php get_template_part('template-parts/search-modal'); ?>

        <?php if (!is_user_logged_in()) : ?>
            <?php
            $login_url    = home_url('/gateway/?view=login');
            $register_url = home_url('/gateway/?view=register');
            ?>
            <div
                class="popup menu-auth-popup"
                data-wp-bind--hidden="!state.showAuthPopup"
                data-wp-watch="callbacks.syncFocus"
                data-wp-on-document--keydown="actions.closeOnEscape"
                hidden>

                <div class="popup__backdrop" data-wp-on--click="actions.closeAuthPopup"></div>

                <div
                    class="popup__dialog"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="menu-auth-popup-title"
                    data-wp-on--keydown="actions.trapFocus">

                    <button
                        type="button"
                        class="popup__close"
                        data-wp-on--click="actions.closeAuthPopup"
                        aria-label="<?php esc_attr_e('Close', 'starwishx'); ?>">
                        <svg class="popup__close-icon" width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                            <path d="M15 5L5 15M5 5l10 10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                        </svg>
                    </button>

                    <div class="popup__body">
                        <h2 id="menu-auth-popup-title" class="popup__title">
                            <?php esc_html_e('Hi!', 'starwishx'); ?>
                        </h2>
                        <p class="popup__text">
                            <?php esc_html_e('Register or log in to your account to add an opportunity.', 'starwishx'); ?>
                        </p>
                    </div>

                    <div class="popup__footer">
                        <a href="<?php echo esc_url($login_url); ?>" class="btn popup__footer--button">
                            <?php esc_html_e('Login', 'starwishx'); ?>
                        </a>
                        <a href="<?php echo esc_url($register_url); ?>" class="btn-secondary popup__footer--button">
                            <?php esc_html_e('Register', 'starwishx'); ?>
                        </a>
                    </div>

                </div>
            </div>
        <?php endif; ?>
    </header>