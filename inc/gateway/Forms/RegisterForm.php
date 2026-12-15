<?php

/**
 * Registration form.
 * 
 * File: inc/gateway/Forms/RegisterForm.php
 */

declare(strict_types=1);

namespace Gateway\Forms;

use Gateway\Enums\GatewayView;

final class RegisterForm extends AbstractForm
{
    #[\Override]
    public function getId(): string
    {
        return GatewayView::REGISTER->value;
    }

    #[\Override]
    public function getLabel(): string
    {
        return _x('Register', 'gateway', 'starwishx');
    }

    #[\Override]
    public function getInitialState(?int $userId = null): array
    {
        return [
            'username'     => '',
            'email'        => '',
            'isSubmitting' => false,
            'success'      => false,
            'error'        => null,
            'fieldErrors'  => ['username' => null, 'email' => null],
        ];
    }

    #[\Override]
    public function render(): string
    {
        $jsId = esc_attr($this->getJsId());
        $this->startBuffer();
?>
        <form class="gateway-form" data-wp-on--submit="actions.<?php echo $jsId; ?>.submit" novalidate>
            <h2 class="gateway-form__title"><?php esc_html_e('Create Account', 'starwishx'); ?></h2>

            <div class="gateway-fields__container" data-wp-bind--hidden="state.forms.<?php echo $jsId; ?>.success">
                <p class="gateway-form__intro"><?php esc_html_e('Enter your details to receive an activation link.', 'starwishx'); ?></p>

                <div class="form-field" data-wp-class--has-error="state.forms.<?php echo $jsId; ?>.fieldErrors.username">
                    <label for="gw-reg-username"><?php echo esc_html_x('Login (latin letters unique username for login)', 'gateway', 'starwishx'); ?></label>
                    <input type="text" id="gw-reg-username" name="username" autocomplete="username" required data-field="username"
                        placeholder="<?php echo esc_attr_x('Latin letters, digits, . - _', 'gateway', 'starwishx'); ?>"
                        data-wp-bind--value="state.forms.<?php echo $jsId; ?>.username"
                        data-wp-bind--disabled="state.forms.<?php echo $jsId; ?>.isSubmitting"
                        data-wp-on--input="actions.<?php echo $jsId; ?>.updateField"
                        <?= $this->invalidAttributes('gw-reg-username', 'username', 'gw-reg-username-hint') ?>>
                    <span id="gw-reg-username-hint" class="label-info exclamation-circle"><?php echo esc_html_x('f.ex.: Oleg12, kat33, grew.panda', 'gateway', 'starwishx'); ?></span>
                    <?= $this->fieldError('gw-reg-username', 'username') ?>
                </div>

                <div class="form-field" data-wp-class--has-error="state.forms.<?php echo $jsId; ?>.fieldErrors.email">
                    <label for="gw-reg-email"><?php echo esc_html_x('Email', 'gateway', 'starwishx'); ?></label>
                    <input type="email" id="gw-reg-email" name="email" autocomplete="email" required data-field="email"
                        data-wp-bind--value="state.forms.<?php echo $jsId; ?>.email"
                        data-wp-bind--disabled="state.forms.<?php echo $jsId; ?>.isSubmitting"
                        data-wp-on--input="actions.<?php echo $jsId; ?>.updateField"
                        <?= $this->invalidAttributes('gw-reg-email', 'email') ?>>
                    <?= $this->fieldError('gw-reg-email', 'email') ?>
                </div>

                <button type="submit" class="btn btn-submit" data-wp-bind--disabled="state.forms.<?php echo $jsId; ?>.isSubmitting">
                    <span data-wp-bind--hidden="state.forms.<?php echo $jsId; ?>.isSubmitting">
                        <?php esc_html_e('Register', 'starwishx'); ?>
                    </span>
                    <span data-wp-bind--hidden="!state.forms.<?php echo $jsId; ?>.isSubmitting">
                        <?php esc_html_e('Registering...', 'starwishx'); ?>
                    </span>
                </button>
            </div>

            <div class="gateway-alert gateway-alert--success" role="status" data-wp-bind--hidden="!state.forms.<?php echo $jsId; ?>.success">
                <?php esc_html_e('Registration successful! Please check your email for the activation link.', 'starwishx'); ?>
            </div>

            <?= $this->errorAlert() ?>

            <div class="gateway-links">
                <a href="?view=login" data-wp-on--click="actions.switchView"><?php esc_html_e('Back to Login', 'starwishx'); ?></a>
            </div>
        </form>
<?php
        return $this->endBuffer();
    }
}
