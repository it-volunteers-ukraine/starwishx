<?php

/**
 * UsersCore — singleton bootstrap for the Users module.
 *
 * Registers:
 *   - user_register           → flag new users as unactivated, detect trusted creators
 *   - after_password_reset    → flip is_activated=true after reset_password() commits
 *   - sw_users_daily_cleanup  → cron handler (finds + wipes inactive subscribers)
 *   - switch_theme            → unschedule the cron when the theme is switched away
 *
 * Log retention is handled by Monolog's RotatingFileHandler — no custom prune cron.
 *
 * File: inc/users/Core/UsersCore.php
 */

declare(strict_types=1);

namespace Users\Core;

use Users\Services\UserCleanupService;
use Users\Services\UserStateService;
use WP_User;

final class UsersCore
{
    public const string CRON_CLEANUP = 'sw_users_daily_cleanup';

    private static ?self $instance = null;

    public static function instance(
        ?UserStateService $stateService = null,
        ?UserCleanupService $cleanupService = null
    ): self {
        return self::$instance ??= new self(
            $stateService ?? new UserStateService(),
            $cleanupService ?? new UserCleanupService(),
        );
    }

    public static function reset(): void
    {
        self::$instance = null;
    }

    private function __construct(
        private readonly UserStateService $stateService,
        private readonly UserCleanupService $cleanupService
    ) {
        $this->bootstrap();
    }

    private function bootstrap(): void
    {
        // Lifecycle hooks. The new password is never read, so only the user
        // is accepted: the plain-text password never enters this module.
        add_action('user_register', [$this, 'onUserRegister'], 10, 1);
        add_action('after_password_reset', [$this, 'onPasswordReset'], 10, 1);

        // Cron handler
        add_action(self::CRON_CLEANUP, [$this->cleanupService, 'runCleanup']);

        // Schedule cron on init (runs after WP-Cron has parsed existing schedules)
        add_action('init', [$this, 'ensureCronSchedules'], 20);

        // switch_theme fires in the request that switches, with this theme still loaded.
        add_action('switch_theme', [$this, 'clearCronSchedules']);
    }

    public function ensureCronSchedules(): void
    {
        if (!wp_next_scheduled(self::CRON_CLEANUP)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON_CLEANUP);
        }
    }

    public function clearCronSchedules(): void
    {
        wp_clear_scheduled_hook(self::CRON_CLEANUP);
    }

    /**
     * Fires after wp_insert_user() succeeds in any context (Gateway, wp-admin,
     * REST, WP-CLI). New users start as unactivated. Accounts made by a trusted
     * creator are marked so the cleanup cron never wipes them.
     */
    public function onUserRegister(int $userId): void
    {
        $this->stateService->initAsUnactivated($userId);

        if ($this->isTrustedCreator()) {
            $this->stateService->markAdminCreated($userId);
        }
    }

    /**
     * Fires after reset_password() commits. Using after_password_reset (not
     * password_reset) avoids flipping the flag if the password save later errors.
     * Clicking the emailed link and successfully setting a password proves
     * email-address ownership — that's the activation signal.
     */
    public function onPasswordReset(WP_User $user): void
    {
        if (!$this->stateService->isActivated($user->ID)) {
            $this->stateService->activate($user->ID, ['trigger' => 'password_reset_link']);
        }
    }

    /**
     * An administrator (wp-admin/user-new.php, REST) or a WP-CLI command.
     * `wp user create` runs as user 0 unless --user is given, so the
     * capability check alone would leave CLI-made subscribers to the cleanup.
     */
    private function isTrustedCreator(): bool
    {
        return (defined('WP_CLI') && WP_CLI) || current_user_can('create_users');
    }

    // --- Public accessors ---

    public function stateService(): UserStateService
    {
        return $this->stateService;
    }

    public function cleanupService(): UserCleanupService
    {
        return $this->cleanupService;
    }
}
