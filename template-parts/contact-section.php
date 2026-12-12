<?php

/**
 * Contact Section — template part
 *
 * Renders: section header (titles), contact info, the form and its success
 * popup. Reactive form powered by Interactivity API store "contact"
 * (inc/contact/Assets); it loads the store itself, so any page that
 * includes this part gets a working form (ContactCore::loadAssets() runs
 * once).
 *
 * Accessibility: each field's error is its description (aria-describedby),
 * not part of its label, and aria-invalid follows it; the success is
 * announced through a status region (the popup is only visual); Send stays
 * focusable while sending (aria-disabled).
 *
 * Accepts $args (via get_template_part 3rd param):
 *   title_small, title_medium, title_big, subtitle
 *
 * File: template-parts/contact-section.php
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

use Contact\Core\ContactCore;

\contact()->loadAssets();

/* ===========================
   Template args (headings)
   =========================== */

$args = wp_parse_args($args ?? [], [
    'title_small'  => __('Contact', 'starwishx'),
    'title_medium' => __('Open to dialogue', 'starwishx'),
    'title_big'    => __('Do you have any questions or suggestions?<br />Leave a request and we will respond within 2 business days.', 'starwishx'),
    'subtitle'     => '',
]);
$title_small  = $args['title_small'];
$title_medium = $args['title_medium'];
$title_big    = wp_kses($args['title_big'], ['br' => []]);
$subtitle     = $args['subtitle'];

/* ===========================
   Contact info (Theme Settings → Common Info)
   =========================== */
// Normalised by the Contact module, shared with the starwishx/contact-card block.
$contact_links = sw_contact_links();
$avatars       = get_field('avatars', 'option');

/* ===========================
   Form config
   =========================== */
// Unique per instance: the section may appear twice (shortcode), ids may not.
$uid         = wp_unique_id('contact-');
$char_limit  = ContactCore::MESSAGE_MAX_LENGTH;
$sprite_path = get_template_directory_uri() . '/assets/img/sprites.svg';
$send_label  = __('Send', 'starwishx');

/**
 * The single-line fields, in form order (the CSS lays them out by position).
 *
 * @var array<string, array{label: string, placeholder: string, type: string, autocomplete: string, maxlength: int, required: bool}> $fields
 */
$fields = [
    'name' => [
        'label'        => __('Your name', 'starwishx'),
        'placeholder'  => __('Enter your name', 'starwishx'),
        'type'         => 'text',
        'autocomplete' => 'name',
        'maxlength'    => ContactCore::NAME_MAX_LENGTH,
        'required'     => true,
    ],
    'phone' => [
        'label'        => __('Phone', 'starwishx'),
        'placeholder'  => __('Enter your phone number', 'starwishx'),
        'type'         => 'tel',
        'autocomplete' => 'tel',
        'maxlength'    => ContactCore::PHONE_MAX_LENGTH,
        'required'     => false,
    ],
    'email' => [
        'label'        => __('Email', 'starwishx'),
        'placeholder'  => __('Enter your email', 'starwishx'),
        'type'         => 'email',
        'autocomplete' => 'email',
        'maxlength'    => ContactCore::EMAIL_MAX_LENGTH,
        'required'     => true,
    ],
];

/* Privacy policy link: Settings → Privacy, captioned with the page title */
$privacy_url = get_privacy_policy_url();

$policy_html = $privacy_url
    ? sprintf(
        /* translators: 1: the Send button's label, 2: privacy policy link, captioned with the page title */
        __('By clicking the “%1$s” button, you automatically agree to the %2$s.', 'starwishx'),
        esc_html($send_label),
        sprintf(
            '<a href="%s" target="_blank" rel="noopener">%s</a>',
            esc_url($privacy_url),
            esc_html(get_the_title((int) get_option('wp_page_for_privacy_policy')))
        )
    )
    : '';

/* ===========================
   Helpers: label, error
   =========================== */
// The asterisk is for the eye: `required` already tells assistive tech.
$render_label = static function (string $id, string $text, bool $is_required): string {
    return sprintf(
        '<label class="label-wrapper" for="%s"><span class="label-text">%s</span>%s</label>',
        esc_attr($id),
        esc_html($text),
        $is_required ? '<span class="label-required" aria-hidden="true">*</span>' : ''
    );
};

// The field's description (aria-describedby): empty, and hidden, while it's valid.
$render_error = static function (string $id, string $field) use ($sprite_path): string {
    return sprintf(
        '<span class="contact-error" id="%1$s" hidden data-wp-bind--hidden="!state.errors.%2$s">'
            . '<svg class="icon" aria-hidden="true"><use href="%3$s#icon-error"></use></svg>'
            . '<span data-wp-text="state.errors.%2$s"></span>'
            . '</span>',
        esc_attr($id),
        esc_attr($field),
        esc_url($sprite_path)
    );
};
?>

<section class="contact-section"
    data-wp-interactive="contact"
    <?= $title_medium ? 'aria-labelledby="' . esc_attr("{$uid}-heading") . '"' : '' ?>>

    <div class="container contact-container">

        <!-- LEFT COLUMN: titles + contact info -->
        <div class="contact-block">

            <?php if ($title_small || $title_medium || $subtitle): ?>
                <header class="contact-titles">
                    <?php if ($title_small): ?>
                        <span class="contact-title-small"><?= esc_html($title_small) ?></span>
                    <?php endif; ?>

                    <?php if ($title_medium): ?>
                        <h2 id="<?= esc_attr("{$uid}-heading") ?>" class="contact-title-medium"><?= esc_html($title_medium) ?></h2>
                    <?php endif; ?>

                    <?php if ($subtitle): ?>
                        <p class="contact-subtitle"><?= esc_html($subtitle) ?></p>
                    <?php endif; ?>
                </header>
            <?php endif; ?>

            <div class="contact-list">
                <?php if ($title_big): ?>
                    <p class="contact-title-big"><?= $title_big // kses'd above: text and <br> only ?></p>
                <?php endif; ?>

                <?php if ($contact_links): ?>
                    <address class="contact-address">
                        <ul class="contact-group">
                            <?php foreach ($contact_links as $link): ?>
                                <li class="contact-item">
                                    <?= sw_svg($link['icon'], 24, null, 'icon') // kses-escaped, aria-hidden ?>
                                    <span class="contact-label"><?= esc_html($link['label']) ?></span>
                                    <a href="<?= esc_url($link['url']) ?>" class="contact-value"<?= $link['external'] ? ' target="_blank" rel="noopener"' : '' ?>><?= esc_html($link['text']) ?></a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </address>
                <?php endif; ?>

                <?php if (! empty($avatars) && is_array($avatars)): ?>
                    <div class="contact-avatars">
                        <?php foreach ($avatars as $avatar):
                            $img_id = $avatar['avatar_image']['ID'] ?? $avatar['avatar_image'] ?? false;
                            if (! $img_id) {
                                continue;
                            }
                            // Decorative (alt=""): the faces add nothing to the links beside them.
                        ?>
                            <div class="contact-avatar-item">
                                <?= wp_get_attachment_image($img_id, [48, 48], false, ['alt' => '']) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- RIGHT COLUMN: form -->
        <form class="contact-form" data-wp-on--submit="actions.submit" novalidate>

            <?php foreach ($fields as $key => $field):
                $id = "{$uid}-{$key}";
            ?>
                <div class="contact-form-field">
                    <?= $render_label($id, $field['label'], $field['required']) ?>
                    <input type="<?= esc_attr($field['type']) ?>"
                        id="<?= esc_attr($id) ?>"
                        name="<?= esc_attr($key) ?>"
                        <?= $key === 'phone' ? 'class="contact-phone-input" data-wp-init="callbacks.initPhone"' : '' ?>
                        autocomplete="<?= esc_attr($field['autocomplete']) ?>"
                        maxlength="<?= esc_attr((string) $field['maxlength']) ?>"
                        <?= $field['required'] ? 'required' : '' ?>
                        placeholder="<?= esc_attr($field['placeholder']) ?>"
                        aria-describedby="<?= esc_attr("{$id}-error") ?>"
                        data-wp-on--input="actions.updateField"
                        data-wp-bind--value="state.fields.<?= esc_attr($key) ?>"
                        data-wp-bind--aria-invalid="state.invalid.<?= esc_attr($key) ?>"
                        data-wp-class--input-error="state.errors.<?= esc_attr($key) ?>">
                    <?= $render_error("{$id}-error", $key) ?>
                </div>
            <?php endforeach; ?>

            <!-- Message -->
            <div class="contact-form-textarea">
                <?= $render_label("{$uid}-message", __('Your message', 'starwishx'), true) ?>
                <span class="textarea-wrapper">
                    <textarea name="message"
                        id="<?= esc_attr("{$uid}-message") ?>"
                        maxlength="<?= esc_attr((string) $char_limit) ?>"
                        required
                        placeholder="<?= esc_attr__('Enter your message', 'starwishx') ?>"
                        aria-describedby="<?= esc_attr("{$uid}-message-error") ?>"
                        data-wp-on--input="actions.updateField"
                        data-wp-bind--value="state.fields.message"
                        data-wp-bind--aria-invalid="state.invalid.message"
                        data-wp-class--input-error="state.errors.message"></textarea>
                    <span class="contact-counter"
                        data-wp-text="state.counterText">0/<?= esc_html((string) $char_limit) ?></span>
                </span>
                <?= $render_error("{$uid}-message-error", 'message') ?>
            </div>

            <!-- Privacy -->
            <?php if ($policy_html): ?>
                <p class="contact-privacy">
                    <?= wp_kses($policy_html, [
                        'a' => ['href' => true, 'target' => true, 'rel' => true],
                    ]) ?>
                </p>
            <?php endif; ?>

            <!-- Honeypot -->
            <div style="display:none !important;">
                <input type="text" name="honeypot" tabindex="-1" autocomplete="off">
            </div>

            <!-- Server error (inline, auto-dismiss) -->
            <div class="contact-error contact-error--server" hidden
                role="alert"
                data-wp-bind--hidden="!state.serverError">
                <svg class="icon" aria-hidden="true">
                    <use href="<?= esc_url($sprite_path) ?>#icon-error"></use>
                </svg>
                <span data-wp-text="state.serverError"></span>
            </div>

            <!-- Submit: aria-disabled, not disabled, so focus stays on it while sending -->
            <button type="submit"
                class="contact-submit"
                data-wp-bind--aria-disabled="state.isSubmitting">
                <span data-wp-bind--hidden="state.isSubmitting">
                    <?= esc_html($send_label) ?>
                </span>
                <span hidden data-wp-bind--hidden="!state.isSubmitting">
                    <?= esc_html__('Sending...', 'starwishx') ?>
                </span>
            </button>
        </form>

    </div>

    <!-- Announces the success: the popup below isn't focused, so it isn't read -->
    <p class="screen-reader-text" role="status" data-wp-text="state.statusText"></p>

    <!-- POPUP: Success (visual; dismissed by a click or after 3 s) -->
    <div class="contact-popup contact-popup-success"
        data-wp-class--is-visible="state.showSuccess"
        data-wp-on--click="actions.dismissPopup">
        <div class="contact-popup-inner">
            <svg class="contact-popup-icon" aria-hidden="true">
                <use href="<?= esc_url($sprite_path) ?>#icon-success"></use>
            </svg>
            <div class="contact-popup-title"
                data-wp-text="state.config.messages.successTitle">
                <?= esc_html__('Thank you!', 'starwishx') ?>
            </div>
            <div class="contact-popup-text"
                data-wp-text="state.config.messages.successText">
                <?= esc_html__('Your message has been sent successfully.', 'starwishx') ?>
            </div>
        </div>
    </div>

    <!-- POPUP: Error (dead — errors shown inline, kept for future redesign) -->
    <!--
    <div class="contact-popup contact-popup-error"
        data-wp-class--is-visible="state.showError"
        data-wp-on--click="actions.dismissPopup"
        role="dialog"
        aria-label="< ?= esc_attr__('Error', 'starwishx') ?>">
        <div class="contact-popup-inner">
            <svg class="contact-popup-icon" aria-hidden="true">
                <use href="< ? = esc_url($sprite_path) ?>#icon-error"></use>
            </svg>
            <div class="contact-popup-title"
                data-wp-text="state.config.messages.errorTitle">
                < ?= esc_html__('Error', 'starwishx') ?>
            </div>
            <div class="contact-popup-text"
                data-wp-text="state.serverError">
                < ?= esc_html__('Something went wrong. Please try again later.', 'starwishx') ?>
            </div>
        </div>
    </div>
    -->

</section>
