<?php

/**
 * Favorites Control (Frontend Version)
 *
 * The heart on a single opportunity or project page, in the
 * starwishx/opportunities store (inc/launchpad/Assets/single-opportunity-store.ts).
 *
 * One native control: the label wraps the checkbox, so a click anywhere on
 * it toggles, and no id is needed (a page can show the control twice).
 * Spans inside, because a label holds phrasing content. With the text
 * shown, it names the checkbox; the icon-only variant hides it, so there
 * the checkbox has an aria-label.
 *
 * Bound to click, not change: only a click can be cancelled, which keeps a
 * guest's checkbox from ticking (actions.toggle). The same markup as the
 * project cards' heart (template-parts/project-card-heart.php).
 *
 * File: template-parts/control-favorites.php
 *
 * Arguments:
 * @var int  $args['post_id']    Optional. Post ID. Defaults to current global ID.
 * @var bool $args['show_label'] Optional. Whether to display the text label. Defaults to true.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

$post_id    = (int) ($args['post_id'] ?? get_the_ID());
$show_label = (bool) ($args['show_label'] ?? true);
$logged_in  = is_user_logged_in();

// Rendered in its current state; state.isFavorite takes over on the client.
$is_favorite = $logged_in && function_exists('favorites') && \favorites()->isUserFavorite($post_id);
?>
<label
    class="control-favorites-wrapper<?php if (!$show_label) echo ' control-favorites-wrapper--icon-only'; ?>"
    data-wp-interactive="starwishx/opportunities"
    <?php echo wp_interactivity_data_wp_context(['id' => $post_id]); ?>>
    <?php if ($show_label) : ?>
        <span
            class="heart-label<?php if ($is_favorite) echo ' is-active'; ?>"
            data-wp-class--is-active="state.isFavorite">
            <span class="heart-label__text">
                <span class="heart-label__text--inactive"><?php esc_html_e('Add to favorites', 'starwishx'); ?></span>
                <span class="heart-label__text--active"><?php esc_html_e('Favorites', 'starwishx'); ?></span>
            </span>
        </span>
    <?php endif; ?>
    <span class="<?php echo $logged_in ? 'heart' : 'heart--img'; ?>"
        title="<?php esc_attr_e('Favorites', 'starwishx'); ?>">
        <input
            type="checkbox"
            class="<?php echo $logged_in ? 'heart__checkbox' : 'heart__checkbox--img'; ?>"
            <?php if (!$show_label) : ?>
            aria-label="<?php esc_attr_e('Toggle Favorite', 'starwishx'); ?>"
            <?php endif; ?>
            <?php if ($is_favorite) echo 'checked'; ?>
            data-wp-bind--checked="state.isFavorite"
            data-wp-on--click="actions.toggle">
        <?php if ($logged_in) : ?>
            <span class="heart__icon"></span>
            <span class="heart__lines" aria-hidden="true">
                <span class="heart__line"></span>
                <span class="heart__line"></span>
                <span class="heart__line"></span>
                <span class="heart__line"></span>
                <span class="heart__line"></span>
                <span class="heart__line"></span>
            </span>
        <?php else : ?>
            <img class="heart__image" src="<?php echo esc_url(get_template_directory_uri()); ?>/assets/img/icon-heart-gradient.svg" alt="">
        <?php endif; ?>
    </span>
</label>
