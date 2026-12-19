<?php

/**
 * Service handling user registration with email activation.
 * Aligns with WordPress native behavior: register with email, then set password via link.
 *
 * File: inc/gateway/Services/RegisterService.php
 */

declare(strict_types=1);

namespace Gateway\Services;

use Gateway\Enums\GatewayView;
use Shared\Policy\EmailPolicy;
use Shared\Policy\UsernamePolicy;
use WP_Error;
use WP_User;

/**
 * Service handling user registration via email activation.
 */
final class RegisterService
{
    /**
     * The roles a self-registered account may get: the Launchpad audience
     * (see BackOfficePolicy). The `default_role` option is used only when it
     * is one of them - a default_role switched to administrator (by mistake,
     * or by an option-overwrite bug in some plugin) must not turn the public
     * form into an admin sign-up.
     */
    private const array SELF_SERVICE_ROLES = ['subscriber', 'contributor'];

    private const string FALLBACK_ROLE = 'subscriber';

    #[\NoDiscard]
    public function handleRegistration(string $username, string $email): bool|WP_Error
    {
        // 1. Basic Validation
        if ($username === '' || $email === '') {
            return new WP_Error('invalid_data', __('Please provide a valid username and email address.', 'starwishx'));
        }

        $emailResult = EmailPolicy::validate($email);
        if (is_wp_error($emailResult)) {
            return $emailResult;
        }

        // 2. Username Format Validation — defense-in-depth.
        // RegisterController's validate_callback already enforces this, but the
        // service can be called from other contexts (tests, wp-cli, future APIs).
        // UsernamePolicy is a strict subset of sanitize_user()'s accepted chars.
        $usernameResult = UsernamePolicy::validate($username);
        if (is_wp_error($usernameResult)) {
            return $usernameResult;
        }

        // 3. Existence Checks (Standard WP behavior allows these leaks on registration for UX)
        // The message also goes in field_errors, so the form shows it under
        // the field (see AbstractApiController's error-shape contract).
        if (username_exists($username)) {
            return self::taken('username_exists', 'username', __('This username is already taken.', 'starwishx'));
        }
        if (email_exists($email)) {
            return self::taken('email_exists', 'email', __('This email is already registered.', 'starwishx'));
        }

        // 4. Create User with Random Password
        $user_id = wp_insert_user([
            'user_login'   => $username,
            'user_email'   => $email,
            'user_pass'    => wp_generate_password(24, true, true),
            'role'         => self::registrationRole(),
        ]);

        if (is_wp_error($user_id)) {
            return $user_id;
        }

        $user = get_user_by('id', $user_id);
        if (!$user instanceof WP_User) {
            return new WP_Error('invalid_data', __('Please provide a valid username and email address.', 'starwishx'));
        }

        // 5. Trigger standard WP registration hook for plugin compatibility
        do_action('register_new_user', $user_id);

        // 6. Send Activation Email
        return $this->sendActivationEmail($user);
    }

    /** A conflict on one field: the banner message, and the same one inline. */
    private static function taken(string $code, string $field, string $message): WP_Error
    {
        return new WP_Error($code, $message, ['field_errors' => [$field => $message]]);
    }

    /**
     * The role for a new account: `default_role` when it is a self-service
     * role, else the fallback (logged - someone should look at the option).
     */
    private static function registrationRole(): string
    {
        $role = (string) get_option('default_role', self::FALLBACK_ROLE);
        if (in_array($role, self::SELF_SERVICE_ROLES, true)) {
            return $role;
        }

        error_log(sprintf(
            '[Gateway] default_role "%s" is not a self-service role; registering as "%s".',
            $role,
            self::FALLBACK_ROLE
        ));
        return self::FALLBACK_ROLE;
    }

    private function sendActivationEmail(WP_User $user): bool|WP_Error
    {
        $key = get_password_reset_key($user);
        if (is_wp_error($key)) {
            return $key;
        }

        // Reuse the Reset Password view
        $activation_url = GatewayView::resetUrl($key, $user->user_login);

        $site_name = wp_specialchars_decode(get_option('blogname'), ENT_QUOTES);
        /* translators: %s: site name */
        $subject   = sprintf(__('[%s] Activate Your Account', 'starwishx'), $site_name);

        /* translators: %s: username */
        $message  = sprintf(__('Welcome, %s!', 'starwishx'), $user->user_login) . "\r\n\r\n";
        $message .= __('To complete your registration and set your password, click the link below:', 'starwishx') . "\r\n";
        $message .= $activation_url . "\r\n\r\n";
        $message .= __('If you did not request this, please ignore this email.', 'starwishx');

        if (!wp_mail($user->user_email, $subject, $message)) {
            // Log but report success: the account exists either way, and the
            // user can ask for a new link through Lost Password.
            error_log("[Gateway] Email failed for registered user: {$user->user_login}");
        }

        return true;
    }
}
