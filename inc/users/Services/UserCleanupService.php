<?php

/**
 * UserCleanupService — finds and wipes inactive (bot-suspected) accounts.
 *
 * Safety rules baked into the query:
 *   - role__in = ['subscriber']                   higher roles never candidates
 *   - is_activated = '0' (exact match, NOT NOT-EXISTS) only users flagged
 *                                                   by this module; legacy users safe
 *   - sw_user_source != 'admin'                   admin-created accounts permanently skipped
 *   - user_registered < now - $olderThanDays days
 *   - number = $batchSize, oldest ID first        next cron picks up the rest
 *
 * Idempotency: runCleanup() holds a lock row in the options table, taken with
 * one INSERT IGNORE, so overlapping WP-Cron fires cannot both run. (A transient
 * is a read then a write: two fires could both see it missing.)
 *
 * File: inc/users/Services/UserCleanupService.php
 */

declare(strict_types=1);

namespace Users\Services;

use Shared\Log\Logger;
use WP_User_Query;

final readonly class UserCleanupService
{
    public const string LOCK_KEY = 'sw_users_cleanup_running';
    public const int LOCK_TTL    = 10 * MINUTE_IN_SECONDS;

    public const int DEFAULT_THRESHOLD_DAYS = 2;
    public const int DEFAULT_BATCH_SIZE     = 50;

    /**
     * @return int[] User IDs that match the inactive-account criteria.
     */
    #[\NoDiscard]
    public function findInactiveAccounts(
        int $olderThanDays = self::DEFAULT_THRESHOLD_DAYS,
        int $batchSize = self::DEFAULT_BATCH_SIZE
    ): array {
        $threshold = gmdate('Y-m-d H:i:s', time() - ($olderThanDays * DAY_IN_SECONDS));

        $query = new WP_User_Query([
            'role__in'    => ['subscriber'],
            'number'      => $batchSize,
            'fields'      => 'ID',
            'orderby'     => 'ID',
            'order'       => 'ASC',
            // No SQL_CALC_FOUND_ROWS / FOUND_ROWS(): the total is never read.
            'count_total' => false,
            'date_query'  => [
                [
                    'column' => 'user_registered',
                    'before' => $threshold,
                    'inclusive' => true,
                ],
            ],
            'meta_query'  => [
                'relation' => 'AND',
                [
                    'key'     => UserStateService::META_ACTIVATED,
                    'value'   => '0',
                    'compare' => '=',
                ],
                [
                    'relation' => 'OR',
                    [
                        'key'     => UserStateService::META_SOURCE,
                        'compare' => 'NOT EXISTS',
                    ],
                    [
                        'key'     => UserStateService::META_SOURCE,
                        'value'   => UserStateService::SOURCE_ADMIN,
                        'compare' => '!=',
                    ],
                ],
            ],
        ]);

        return array_map(intval(...), (array) $query->get_results());
    }

    /**
     * Delete a user account. WordPress fires the `delete_user` action,
     * which cascades to favorites + notifications cleanup via their
     * existing listeners — no extra work here.
     *
     * The log outlives the account, so it keeps no email or login: a keyed
     * hash of the email still lets a support request be matched to an entry.
     */
    public function wipeAccount(int $userId, string $reason): bool
    {
        if ($userId <= 0) {
            return false;
        }

        $user = get_userdata($userId);
        if (!$user) {
            return false;
        }

        // wp_delete_user is defined in wp-admin/includes/user.php — cron context
        // doesn't load admin includes by default, so pull it in defensively.
        if (!function_exists('wp_delete_user')) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }

        $context = [
            'userId'     => $userId,
            'emailHash'  => wp_hash(strtolower($user->user_email)),
            'registered' => $user->user_registered,
            'reason'     => $reason,
        ];

        $deleted = wp_delete_user($userId, null);

        if ($deleted) {
            Logger::info('Users', 'Wiped inactive account', $context);
        } else {
            Logger::error('Users', 'Failed to wipe inactive account', $context);
        }

        return (bool) $deleted;
    }

    /**
     * Cron entry point — locked, batch-limited.
     */
    public function runCleanup(): void
    {
        if (!$this->acquireLock()) {
            return;
        }

        try {
            $days = self::DEFAULT_THRESHOLD_DAYS;
            $ids  = $this->findInactiveAccounts($days);
            if ($ids === []) {
                return;
            }

            $reason = "inactive_over_{$days}_days";
            $wiped  = 0;
            foreach ($ids as $userId) {
                if ($this->wipeAccount($userId, $reason)) {
                    $wiped++;
                }
            }

            Logger::info('Users', 'Cleanup batch complete', [
                'candidates' => count($ids),
                'wiped'      => $wiped,
            ]);
        } finally {
            $this->releaseLock();
        }
    }

    /**
     * One INSERT IGNORE against the unique option_name: of two racing fires,
     * exactly one inserts the row. The value is the lock's expiry, so a lock
     * left by a run that died (fatal error, time limit) is cleared once stale.
     * Raw SQL on purpose: add_option() is ON DUPLICATE KEY UPDATE, which
     * overwrites instead of failing, and the options caches are not involved.
     */
    private function acquireLock(): bool
    {
        global $wpdb;

        $now = time();

        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
            self::LOCK_KEY,
            $now
        ));

        return (bool) $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
            self::LOCK_KEY,
            (string) ($now + self::LOCK_TTL)
        ));
    }

    private function releaseLock(): void
    {
        global $wpdb;

        $wpdb->delete($wpdb->options, ['option_name' => self::LOCK_KEY]);
    }
}
