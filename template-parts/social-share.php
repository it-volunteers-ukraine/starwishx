<?php

/**
 * Template Part: Social Share
 *
 * The Share button and its panel: copy the page's link, or share it on a
 * network (SocialShare\Enums\Network). Each popover's own state is in its
 * data-wp-context; the store is inc/social-share/Assets.
 *
 * Usage:
 *   get_template_part('template-parts/social-share', null, ['post_id' => $post_id]);
 *
 * File: template-parts/social-share.php
 */

declare(strict_types=1);

use SocialShare\Enums\Network;

defined('ABSPATH') || exit;

$post_id = (int) ($args['post_id'] ?? get_the_ID());

// Nothing to share when visitors can't open the page (a draft's preview).
if (!is_post_publicly_viewable($post_id)) {
    return;
}

social_share()->enqueueAssets();

$url = (string) get_permalink($post_id);

// WordPress returns a title ready for HTML ("&#8211;"); a message is plain text.
$title = get_the_title($post_id)
    |> wp_strip_all_tags(...)
    |> (static fn(string $text): string => html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

$panel_id = wp_unique_id('social-share-panel-');

// inc/social-share/Assets/stores.ts: ShareContext
$context = wp_interactivity_data_wp_context([
    'isOpen'     => false,
    'statusText' => '',
    'shareUrl'   => $url,
]);
?>

<div
    class="social-share"
    data-wp-interactive="social-share"
    <?= $context; // escaped by wp_interactivity_data_wp_context() ?>
    data-wp-on-document--click="actions.closeFromOutside"
    data-wp-on-document--focusin="actions.closeFromOutside"
    data-wp-on-document--keydown="actions.handleKeydown">

    <button
        type="button"
        class="social-share__trigger"
        data-social-share-trigger
        aria-controls="<?= esc_attr($panel_id); ?>"
        aria-expanded="false"
        data-wp-bind--aria-expanded="context.isOpen"
        data-wp-on--click="actions.toggle">
        <?php esc_html_e('Social share', 'starwishx'); ?>
        <?php sw_svg_e('icon-share', 24); ?>
    </button>

    <div
        id="<?= esc_attr($panel_id); ?>"
        class="social-share__panel"
        data-wp-bind--hidden="!context.isOpen"
        hidden>

        <?php // <menu>: a list of commands. role="list" keeps it a list in Safari (list-style: none). ?>
        <menu class="social-share__links" role="list" aria-label="<?= esc_attr__('Share via', 'starwishx'); ?>">
            <li>
                <button
                    type="button"
                    class="social-share__action social-share__action--copy"
                    aria-label="<?= esc_attr__('Copy link', 'starwishx'); ?>"
                    data-wp-on--click="actions.copyLink">
                    <?php sw_svg_e('icon-link', 24); ?>
                </button>
            </li>
            <?php foreach (Network::cases() as $network) :
                /* translators: %s: network name, e.g. Facebook */
                $label = sprintf(__('Share on %s', 'starwishx'), $network->name); ?>
                <li>
                    <a
                        class="social-share__action"
                        href="<?= esc_url($network->shareUrl($url, $title), ['https', 'viber']); ?>"
                        <?php if ($network->opensPage()) : ?>
                        target="_blank"
                        rel="noopener noreferrer"
                        <?php endif; ?>
                        aria-label="<?= esc_attr($label); ?>"
                        data-wp-on--click="actions.closeOnLink">
                        <?php sw_svg_e($network->value, 24); ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </menu>

        <?php // <output> is a live region by itself. Keep it empty here: the styles use :empty. ?>
        <output class="social-share__status" data-wp-text="context.statusText"></output>
    </div>
</div>
