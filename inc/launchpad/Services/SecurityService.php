<?php
// File: inc/launchpad/Services/SecurityService.php
declare(strict_types=1);

namespace Launchpad\Services;

use Shared\Policy\PasswordPolicy;
use WP_Error;

final readonly class SecurityService
{
    /**
     * Changes user password after verifying the current one.
     */
    #[\NoDiscard]
    public function changePassword(
        int $userId,
        #[\SensitiveParameter] string $currentPassword,
        #[\SensitiveParameter] string $newPassword
    ): true|WP_Error
    {
        $user = get_userdata($userId);

        if (!$user || !wp_check_password($currentPassword, $user->user_pass, $user->ID)) {
            return new WP_Error('invalid_password', __('The current password you entered is incorrect.', 'starwishx'));
        }

        // Full policy validation (same rules as Gateway)
        $validation = PasswordPolicy::validate($newPassword, $user);
        if (is_wp_error($validation)) {
            return $validation;
        }

        wp_set_password($newPassword, $userId);

        return true;
    }
}
