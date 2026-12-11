<?php

/**
 * Template Part: Compact Opportunity Card (for project tabs)
 *
 * Used inside data-wp-each loop - context.item provides card data.
 * Fields: item.id, item.title, item.url, item.excerpt, item.thumbnail, item.date
 *
 * Two hearts, one shown at a time: on the image from the tabland breakpoint
 * up, in the body below it, where the image is hidden (_single-project.scss).
 *
 * File: template-parts/project-card-opportunity.php
 */

defined('ABSPATH') || exit;
?>

<article class="project-card project-card--opportunity">
    <div class="project-card__link">
        <figure class="project-card__image-wrapper">
            <?php
            // For the mouse only: the title below is the same link, with a
            // name. The heart is its sibling, not inside it.
            ?>
            <a data-wp-bind--href="context.item.url" class="project-card__image-link" tabindex="-1" aria-hidden="true">
                <img
                    class="project-card__image"
                    data-wp-bind--src="context.item.thumbnail"
                    data-wp-bind--hidden="!context.item.thumbnail"
                    alt=""
                    loading="lazy" />
                <div class="project-card__image-placeholder" data-wp-bind--hidden="context.item.thumbnail">
                    <img class="project-card__fallback-icon" src="<?php echo get_template_directory_uri(); ?>/assets/img/icon-opportunities-gradient.svg" alt="">
                </div>
            </a>
            <?php get_template_part('template-parts/project-card-heart', null, ['show_label' => false]); ?>
        </figure>
    </div>
    <div class="project-card__body">
        <div class="project-card__meta">
            <span class="project-card__date" data-wp-text="context.item.date"></span>
            <?php get_template_part('template-parts/project-card-heart'); ?>
        </div>
        <a data-wp-bind--href="context.item.url" class="project-card__link--title">
            <h3 class="project-card__title" data-wp-text="context.item.title"></h3>
        </a>
        <p class="project-card__excerpt" data-wp-text="context.item.excerpt"></p>
    </div>
</article>
