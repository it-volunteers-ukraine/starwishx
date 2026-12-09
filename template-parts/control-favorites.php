<?php

/**
 * Favorites Control (Frontend Version)
 *
 * File: template-parts/control-favorites.php
 *
 * Arguments:
 * @var int  $args['post_id']    Optional. Post ID. Defaults to current global ID.
 * @var bool $args['show_label'] Optional. Whether to display the text label. Defaults to true.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) exit;

// Data Normalization
$post_id    = isset($args['post_id']) ? (int) $args['post_id'] : get_the_ID();
$show_label = isset($args['show_label']) ? (bool) $args['show_label'] : true;

// SSR: Determine initial favorite state so the server renders the correct HTML.
// The JS getter (state.isFavorite) takes over for reactivity on the client.
$is_favorite  = function_exists('favorites') && \favorites()->isUserFavorite($post_id);
$nolabel_attr = "";

// With the text shown, the <label for> below names the checkbox ("Add to
// favorites" / "Favorites"); an aria-label would replace that visible wording.
// The icon-only variant hides the text (display:none), so there the checkbox
// keeps an aria-label of its own.
$aria_label_attr = '';

// Dynamic modifier class so CSS can adjust margins/gaps when the label is missing
$wrapper_classes = ['control-favorites-wrapper'];
if (! $show_label) {
    $wrapper_classes[] = 'control-favorites-wrapper--icon-only';
    $nolabel_attr = "-nolabel"; // in case 2 different kind controls of same id same time
    $aria_label_attr = ' aria-label="' . esc_attr__('Toggle Favorite', 'starwishx') . '"';
}
?>
<div
    class="<?php esc_attr_e(implode(' ', $wrapper_classes)) ?>"
    data-wp-interactive="starwishx/opportunities"
    data-wp-context='{ "id": <?= (int)$post_id ?> }'>
    <label
        for="favorite-<?= esc_attr((string) $post_id) . $nolabel_attr ?>"
        class="heart-label<?php if ($is_favorite) echo ' is-active'; ?>"
        data-wp-class--is-active="state.isFavorite">
        <span class="heart-label__text">
            <span class="heart-label__text--inactive"><?php esc_html_e('Add to favorites', 'starwishx'); ?></span>
            <span class="heart-label__text--active"><?php esc_html_e('Favorites', 'starwishx'); ?></span>
        </span>
    </label>

    <?php if (is_user_logged_in()) : ?>
        <div class="heart" title="<?php esc_attr_e('Favorites', 'starwishx'); ?>">
            <input
                type="checkbox"
                class="heart__checkbox"
                id="favorite-<?= esc_attr((string) $post_id) . $nolabel_attr ?>"
                data-id="<?= esc_attr((string) $post_id) ?>"
                <?php if ($is_favorite) echo 'checked '; ?>data-wp-bind--checked="state.isFavorite"
                data-wp-on--change="actions.toggle"<?= $aria_label_attr ?>>
            <div class="heart__icon"></div>
            <div class="heart__lines" aria-hidden="true">
                <span class="heart__line"></span>
                <span class="heart__line"></span>
                <span class="heart__line"></span>
                <span class="heart__line"></span>
                <span class="heart__line"></span>
                <span class="heart__line"></span>
            </div>
        </div>
    <?php else : ?>
        <div class="heart--img" title="<?php esc_attr_e('Favorites', 'starwishx'); ?>">
            <input
                type="checkbox"
                class="heart__checkbox--img"
                id="favorite-<?= esc_attr((string) $post_id) . $nolabel_attr ?>"
                data-id="<?= esc_attr((string) $post_id) ?>"
                <?php if ($is_favorite) echo 'checked '; ?>data-wp-bind--checked="state.isFavorite"
                data-wp-on--change="actions.toggle"<?= $aria_label_attr ?>>
            <img class="heart__image" src="<?php echo get_template_directory_uri(); ?>/assets/img/icon-heart-gradient.svg" alt="">
        </div>
    <?php endif ?>

</div>