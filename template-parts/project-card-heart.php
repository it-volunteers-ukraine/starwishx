<?php

/**
 * Template Part: the favorites heart on a project's opportunity card
 *
 * Used inside data-wp-each loop of the starwishx/projects store.
 *
 * One native control: the label wraps the checkbox, so a click anywhere on
 * it toggles, and no id is needed. Spans inside, because a label holds
 * phrasing content. With the text shown, it names the checkbox; the icon-only
 * variant hides it, so there the checkbox has an aria-label.
 *
 * Bound to click, not change: only a click can be cancelled, which keeps a
 * guest's checkbox from ticking (actions.toggleFavorite).
 *
 * File: template-parts/project-card-heart.php
 *
 * Arguments:
 * @var bool $args['show_label'] Optional. Whether to display the text label. Defaults to true.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

$show_label = (bool) ($args['show_label'] ?? true);
$logged_in  = is_user_logged_in();
?>
<label class="control-favorites-wrapper<?php if (!$show_label) echo ' control-favorites-wrapper--icon-only'; ?>">
    <?php if ($show_label) : ?>
        <span class="heart-label" data-wp-class--is-active="state.isFavorited">
            <span class="heart-label__text">
                <span class="heart-label__text--inactive">
                    <?php esc_html_e('Add to favorites', 'starwishx'); ?>
                </span>
                <span class="heart-label__text--active">
                    <?php esc_html_e('In favorites', 'starwishx'); ?>
                </span>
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
            data-wp-bind--checked="state.isFavorited"
            data-wp-on--click="actions.toggleFavorite">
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
