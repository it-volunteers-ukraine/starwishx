<?php

/**
 * Template part for showing a post inside the term-posts-list (used by taxonomy-category-oportunities.php)
 * File: template-parts/content-opportunity-list.php
 */

if (! defined('ABSPATH')) {
    exit;
}


// Get raw data (safe, loop-context aware)
$post_id       = get_the_ID();
$date_ends     = sw_format_date_for_ui((string) get_post_meta($post_id, 'opportunity_date_ends', true));
$raw_excerpt   = get_post_field('post_excerpt', $post_id, 'raw');
$post = get_post($post_id);
$raw_description = $post ? $post->post_content : '';
// Priority logic: Native excerpt > opportunity_description meta
// (Explicitly checks for non-whitespace content to avoid space-only strings)
$display_text = (! empty(trim($raw_excerpt)))
    ? $raw_excerpt
    : $raw_description;

?>
<article id="post-<?php the_ID(); ?>" <?php post_class('opportunity-list-item'); ?>>
    <a class="oli-link" href="<?php the_permalink(); ?>">
        <div class="oli-thumbnail">
            <?php if (has_post_thumbnail()) :
                the_post_thumbnail('medium');
            else :
                echo '<div class="oli-placeholder">No img</div>';
            endif; ?>
            <div class="oli-meta">
                <!-- <span class="oli-posttype">< ?php echo esc_html(get_post_type()); ? ></span> -->
                <!-- <span class="oli-date">< ?php echo get_the_date('d.m.y'); ? ></span> -->
                <?php if ($date_ends !== '') : ?>
                    <span class="oli-date">Діє до: <?php echo esc_html($date_ends); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="oli-content">
            <h2 class="oli-title"><?php the_title(); ?></h2>

            <div class="oli-excerpt">
                <!-- < ?php echo wp_kses_post(wp_trim_words(get_the_excerpt(), 30, '...')); ? > -->
                <?php
                // Clean, truncate, and safely output
                echo wp_kses_post(wp_trim_words($display_text, 24, '...'));
                ?>
            </div>
        </div>
    </a>
</article>