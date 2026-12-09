<?php

function _themeprefix_theme_setup()
{
  /**
   * ! does not need for WP 6.7+
   * see https://make.wordpress.org/core/2024/10/21/i18n-improvements-6-7/
   **/
  // load_theme_textdomain(wp_get_theme()->get('TextDomain'), get_template_directory() . '/languages');

  add_theme_support('automatic-feed-links');
  add_theme_support('title-tag');
  add_theme_support('post-thumbnails');

  register_nav_menus(
    array(
      'menu-1' => esc_html__('Primary', 'starwishx'),
      'menu-header' => esc_html__('Header', 'starwishx'),
      'menu-footer' => esc_html__('Footer', 'starwishx'),
    )
  );

  add_theme_support(
    'html5',
    array(
      'search-form',
      'comment-form',
      'comment-list',
      'gallery',
      'caption',
      'style',
      'script',
    )
  );

  add_post_type_support('page', 'excerpt');

  add_theme_support('customize-selective-refresh-widgets');

  add_theme_support(
    'custom-logo',
    array(
      'height'      => 250,
      'width'       => 250,
      'flex-width'  => true,
      'flex-height' => true,
    )
  );

  // Block editor canvas: base typography and the global utilities blocks rely
  // on (src/scss/editor.scss), scoped by WordPress under .editor-styles-wrapper.
  add_theme_support('editor-styles');
  add_editor_style('assets/css/editor.css');
}
add_action('after_setup_theme', '_themeprefix_theme_setup');

/**
 * Keep build and archive folders out of theme file scans. WordPress looks for
 * page templates one directory deep, so the build's `production/` copy listed
 * every root template twice - and the Contacts page ended up assigned a stale
 * build copy. Core already excludes node_modules, vendor, CVS and
 * bower_components.
 */
add_filter('theme_scandir_exclusions', function (array $exclusions): array {
  return array_merge($exclusions, ['production', '.void', 'docs']);
});

/** add fonts */
function sw_google_fonts_url(): string
{
  return 'https://fonts.googleapis.com/css2?family=Inter:ital,opsz,wght@0,14..32,100..900;1,14..32,100..900&family=Urbanist:wght@900&display=swap';
}

function add_google_fonts()
{
  wp_enqueue_style('google_web_fonts', sw_google_fonts_url(), array(), null);
}
add_action('wp_enqueue_scripts', 'add_google_fonts');

// The same fonts inside the block editor canvas (an iframe since WP 7.0;
// enqueue_block_assets runs into it). Not via add_editor_style(): for a remote
// URL core would wp_remote_get() Google Fonts on every editor load.
add_action('enqueue_block_assets', function () {
  if (is_admin()) {
    add_google_fonts();
  }
});


/**
 * Customizer additions.
 */
require get_template_directory() . '/inc/customizer.php';


function _themeprefix_theme_scripts()
{
  $version = wp_get_theme()->get('Version');


  wp_register_style('_themeprefix-style', get_stylesheet_uri(), [], $version);

  // Built assets carry a content-hash version from their .asset.php.
  $app_css       = \Shared\Build\AssetFile::read('assets/css/app.css');
  $logged_in_css = \Shared\Build\AssetFile::read('assets/css/app-logged-in.css');
  wp_register_style('app', $app_css['url'], [], $app_css['version'], 'all');
  wp_register_style('app-logged-in', $logged_in_css['url'], [], $logged_in_css['version'], 'all');

  wp_enqueue_style('_themeprefix-style');
  wp_enqueue_style('app');
  if (is_user_logged_in()) {
    wp_enqueue_style('app-logged-in');
  }

  $app_js = \Shared\Build\AssetFile::read('assets/js/app.js');
  wp_register_script('app', $app_js['url'], $app_js['dependencies'], $app_js['version'], [
    'in_footer' => true,
    'strategy'   => 'defer',
  ]);

  wp_enqueue_script('app');
}
add_action('wp_enqueue_scripts', '_themeprefix_theme_scripts');

/**
 * Scripts and styles loaded only where they are used: registered once here,
 * enqueued by their consumers.
 *
 * - swiper (152 KB JS + 15 KB CSS): only the legacy acf/projects block on the
 *   home page uses it, until that page is swapped to the native
 *   starwishx/projects - then Swiper can leave the theme.
 * - sw-scroll-dots: position dots for native scroll-snap rows
 *   (src/js/scroll-dots.js), used by archive-news.php.
 *
 * Registered on `init` rather than wp_enqueue_scripts so the handles exist
 * wherever a consumer asks for them: at the top of a template (which runs
 * before wp_head), or in an ACF block's enqueue_assets callback.
 */
function _themeprefix_register_ondemand_assets()
{
  $version = wp_get_theme()->get('Version');

  wp_register_style('swiper', get_template_directory_uri() . '/assets/css/swiper-bundle.min.css', [], $version);
  wp_register_script('swiper', get_template_directory_uri() . '/assets/js/vendor/swiper-bundle.min.js', [], $version, [
    'in_footer' => true,
    'strategy'  => 'defer',
  ]);

  $dots = \Shared\Build\AssetFile::read('assets/js/scroll-dots.js');
  wp_register_script('sw-scroll-dots', $dots['url'], $dots['dependencies'], $dots['version'], [
    'in_footer' => true,
    'strategy'  => 'defer',
  ]);
}
add_action('init', '_themeprefix_register_ondemand_assets');


require_once get_template_directory() . '/inc/acf/blocks/blocks-init.php';


add_action('init', '_themeprefix_acf_options_page', 20);
function _themeprefix_acf_options_page()
{
  if (!function_exists('acf_add_options_page')) return;

  acf_add_options_page(array(
    'page_title'    => 'Theme General Settings',
    'menu_title'    => 'Theme Settings',
    'menu_slug'     => 'theme-general-settings',
    'capability'    => 'edit_posts',
    'redirect'      => false
  ));

  acf_add_options_sub_page(array(
    'page_title'    => 'Theme Header Settings',
    'menu_title'    => 'Header',
    'parent_slug'   => 'theme-general-settings',
  ));

  acf_add_options_sub_page(array(
    'page_title'    => 'Theme Footer Settings',
    'menu_title'    => 'Footer',
    'parent_slug'   => 'theme-general-settings',
  ));
  acf_add_options_sub_page(array(
    'page_title' => 'Theme Common Info Settings',
    'menu_title' => 'Common Info',
    'parent_slug' => 'theme-general-settings',
  ));
}


/**
 * UI helpers for header template.
 * These render search trigger, language switcher, and mobile variants.
 * The search triggers open the #searchModal dialog (template-parts/search-modal.php)
 * through src/js/_search-dialog.ts, which finds them by aria-controls.
 * Phase 2 will migrate these into the Menu module's Interactivity API layer.
 */
if (! function_exists('yourtheme_search_trigger')) {
  function yourtheme_search_trigger()
  {
?>
    <button type="button" class="menu-item menu-item-search" aria-haspopup="dialog" aria-controls="searchModal" aria-label="<?php esc_attr_e('Search', 'starwishx'); ?>">
      <svg class="search-icon" width="16" height="16" aria-hidden="true">
        <use xlink:href="<?php echo esc_url(get_template_directory_uri() . '/assets/img/sprites.svg#icon-find'); ?>"></use>
      </svg>
    </button>
  <?php
  }
}

if (! function_exists('yourtheme_language_switcher')) {
  function yourtheme_language_switcher()
  {
  ?>
    <div class="menu-item menu-item-lang" role="group" aria-label="<?= esc_attr__('Language', 'starwishx'); ?>">
      <div class="lang">
        <button class="lang-btn">УКР</button>
        <span class="lang-separator">|</span>
        <button class="lang-btn">ENG</button>
      </div>
    </div>
  <?php
  }
}

if (! function_exists('yourtheme_mobile_search_lang')) {
  function yourtheme_mobile_search_lang()
  {
  ?>
    <div class="search-language-container">
      <button type="button" class="search-icon" aria-haspopup="dialog" aria-controls="searchModal" aria-label="<?php esc_attr_e('Search', 'starwishx'); ?>">
        <svg width="16" height="16" aria-hidden="true">
          <use xlink:href="<?php echo esc_url(get_template_directory_uri() . '/assets/img/sprites.svg#icon-find'); ?>"></use>
        </svg>
      </button>
      <!-- <div class="language-switch">
        <button class="lang-btn">УКР</button>
        <span class="lang-separator">|</span>
        <button class="lang-btn">ENG</button>
      </div> -->
      <?php get_template_part('template-parts/control-header-translate', null, ['variant' => 'mobile']); ?>
    </div>
<?php
  }
}

// disable dark mode
// add_action('wp_head', function () {
//   echo '<meta name="color-scheme" content="light">';
// });

// Composer autoload (email validation, logging, the IDN polyfill)
require_once get_template_directory() . '/vendor/autoload.php';

// init for Shared infrastructure
require_once get_template_directory() . '/inc/shared/setup.php';

// init for Users - user-lifecycle state (is_activated, moderation_status)
// Loads before Gateway so user_register / after_password_reset / login hooks
// are registered before Gateway starts firing them.
require_once get_template_directory() . '/inc/users/setup.php';

// init for Menu - header navigation module
require_once get_template_directory() . '/inc/menu/setup.php';

// init for Gateway - auth module
require_once get_template_directory() . '/inc/gateway/setup.php';

// init for Favorites - shared favorites module
require_once get_template_directory() . '/inc/favorites/setup.php';

// init for Comments - interactive comments/reviews module
require_once get_template_directory() . '/inc/comments/setup.php';

// init for Notifications - comment notification queue & delivery
require_once get_template_directory() . '/inc/notifications/setup.php';

// init for Chat - notification center & support messaging
require_once get_template_directory() . '/inc/chat/setup.php';

// init for Launchpad - user's dashboard
require_once get_template_directory() . '/inc/launchpad/setup.php';

// Feature flag: SEO-friendly category URLs for Listing (/opportunities/{slug}/)
// Toggling this changes the rewrite rules, so bump ListingCore::REWRITE_VERSION
// alongside it to flush them on the next request.
define('LISTING_PRETTY_CATEGORY_URLS', true);

// init for Tour — guided onboarding with shepherd.js
require_once get_template_directory() . '/inc/tour/setup.php';

// init for Listing - search & filter opportunities
require_once get_template_directory() . '/inc/listing/setup.php';

// init for Projects - single project page
require_once get_template_directory() . '/inc/projects/setup.php';

// init for Contact - contact form module
require_once get_template_directory() . '/inc/contact/setup.php';

// init for Social Share - share popover for single CPT pages
require_once get_template_directory() . '/inc/social-share/setup.php';

// init for News - /news/{category}/ routing and archive queries
require_once get_template_directory() . '/inc/news/setup.php';

// init for Blocks - native block.json blocks (inc/blocks/{slug}/), coexisting with inc/acf/blocks
require_once get_template_directory() . '/inc/blocks/setup.php';

require_once get_template_directory() . '/inc/news-taxonomy-metabox.php';


/**
 * Place CPT Opportunity Single Template along with others
 */
add_filter('single_template', function ($template) {
  if (is_singular('opportunity')) {
    $alt = locate_template('templates/single-opportunity.php');
    if ($alt) {
      return $alt;
    }
  }
  return $template;
});

/**
 * Place CPT Project Single Template
 */
add_filter('single_template', function ($template) {
  if (is_singular('project')) {
    $alt = locate_template('templates/single-project.php');
    if ($alt) {
      return $alt;
    }
  }
  return $template;
});

/**
 * Place CPT News Single Template
 */
add_filter('single_template', function ($template) {
  if (is_singular('news')) {
    $alt = locate_template('templates/single-news.php');
    if ($alt) {
      return $alt;
    }
  }
  return $template;
});

// Rewrite rules for /news/{category}/ live in inc/news/Core/NewsCore.php.
// inc/rewrites.php was removed: its news-by-category rule is superseded, and
// its search rule never matched because the regex carried a leading slash.

// "Load more" moved off admin-ajax onto REST: news/v1/posts
// (inc/news/Api/ArchiveController.php)


require_once get_template_directory() . '/inc/theme-helpers.php';

/**
 * Disable default WordPress search query on SPA-style pages and CPT archives
 * to prevent interference with client-side search using `?s=`.
 *
 * Each entry in $target_slugs defines how WordPress should resolve the URL
 * after the search flag is stripped:
 *
 *   'type' => 'page'      — standard WP page; resolved via `pagename`
 *   'type' => 'post_type' — CPT archive; resolved via `post_type` (the registered
 *                           post type ID, which may differ from the archive slug)
 *
 * Example: the `opportunity` CPT uses `opportunities` as its archive slug
 * (`has_archive_slug`), so the array key is the URL segment (`opportunities`)
 * while `post_type` holds the actual registered ID (`opportunity`).
 *
 * @param array $vars The array of parsed query variables.
 * @return array The modified array of query variables.
 */
function sw_clear_search_flags_on_spa($vars)
{
  /** @var array<string, array{type: string, post_type?: string}> $target_slugs */
  $target_slugs = [
    'listing'       => ['type' => 'page'],
    'launchpad'     => ['type' => 'page'],
    'gateway'       => ['type' => 'page'],

    // Archive slug `opportunities` maps to CPT ID `opportunity`.
    // These differ because `has_archive_slug` is set independently
    // from the post type name in the CPT registration.
    'opportunities' => ['type' => 'post_type', 'post_type' => 'opportunity'],
  ];

  if (!isset($vars['s']) && !isset($vars['country'])) {
    return $vars;
  }

  $request_uri = $_SERVER['REQUEST_URI'] ?? '';
  $path        = parse_url($request_uri, PHP_URL_PATH);

  // Strip the subdirectory prefix for non-root WP installs.
  // e.g. WP lives at /app/, request is /app/opportunities → we want /opportunities.
  $script_name = $_SERVER['SCRIPT_NAME'] ?? '';
  $install_dir = dirname($script_name);

  if ($install_dir !== '/' && strpos($path, $install_dir) === 0) {
    $path = substr($path, strlen($install_dir));
  }

  $path          = trim($path, '/');
  $segments      = explode('/', $path);
  $first_segment = $segments[0];

  // Only act on explicitly registered slugs.
  if (!array_key_exists($first_segment, $target_slugs)) {
    return $vars;
  }

  // Remove the search flag so WP doesn't enter search mode.
  unset($vars['s']);
  unset($vars['country']);

  $config = $target_slugs[$first_segment];

  if ($config['type'] === 'post_type') {
    // Point WP to the CPT archive using the registered post type ID,
    // not the archive slug. Without this, WP has no `post_type` var
    // to resolve after `s` is removed and will return a 404.
    $vars['post_type']         = $config['post_type'];
    $vars['post_type_archive'] = $config['post_type'];
  } elseif ($config['type'] === 'page' && !isset($vars['pagename'])) {
    // For regular pages, restore `pagename` so WP can resolve the page.
    // WP drops `pagename` in favour of `s` when a search query is present,
    // so we need to put it back after unsetting `s`.
    $vars['pagename'] = $first_segment;
  }

  return $vars;
}
add_filter('request', 'sw_clear_search_flags_on_spa', 10, 1);

/**
 * Should partially disable XML-RPC & remove trace from <head>
 */
add_filter('xmlrpc_enabled', '__return_false');
add_filter('xmlrpc_methods', '__return_empty_array');
remove_action('wp_head', 'rsd_link');

/**
 * Array of OpenGraph images fo RM
 */
if (defined('RANK_MATH_VERSION')) {

  add_action('rank_math/opengraph/facebook/add_additional_images', function ($image) {
    if (is_singular() && has_post_thumbnail()) {
      return;
    }

    $uploads = wp_get_upload_dir();
    $base    = trailingslashit($uploads['baseurl']);

    $image->add_image([
      'url'    => $base . '2026/05/og-starwishx-2x.webp',
      'width'  => 2400,
      'height' => 1260,
      'type'   => 'image/webp',
      'alt'    => 'StarWishX',
    ]);

    $image->add_image([
      'url'    => $base . '2026/05/og-starwishx.jpg',
      'width'  => 1200,
      'height' => 630,
      'type'   => 'image/jpeg',
      'alt'    => 'StarWishX',
    ]);
  });

  add_filter('rank_math/opengraph/twitter/image_array', function ($image) {
    if (is_singular() && has_post_thumbnail()) {
      return;
    }

    $uploads = wp_get_upload_dir();
    $base    = trailingslashit($uploads['baseurl']);
    return [
      'url'    => $base . '2026/05/og-starwishx-2x.webp',
      'width'  => 2400,
      'height' => 1260,
      'type'   => 'image/webp',
    ];
  });
}

/**
 * Disables the threshold for omitting the 'loading' attribute on images.
 *
 * The 'wp_omit_loading_attr_threshold' filter is used by WordPress to determine when to omit the 'loading' attribute on images by default threshold is 3. Here we setting the threshold to 0, this filter ensures that the 'loading' attribute is always included on images.
 *
 * @param int $omit_threshold The current threshold for omitting the 'loading' attribute.
 * @return int 0, which disables the threshold and ensures the 'loading' attribute is always included.
 */
add_filter('wp_omit_loading_attr_threshold', function ($omit_threshold) {
  return 0;
});

add_filter('wp_is_application_passwords_available', '__return_false');

if (defined('WP_ENVIRONMENT_TYPE') && WP_ENVIRONMENT_TYPE === 'local') {
  add_filter('acf/settings/enable_acf_ai', '__return_true');
}
