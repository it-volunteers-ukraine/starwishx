<?php

/**
 * Users module: who the inactive-account cleanup may wipe, its lock, what it
 * logs, and the lifecycle hooks that feed it (user_register,
 * after_password_reset, switch_theme).
 *
 * The WP-CLI branch of UsersCore::isTrustedCreator() is not covered here:
 * defining WP_CLI would leak into every later test of the run.
 *
 * File: tests/php/Users/UserCleanupServiceTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Users;

use Monolog\Handler\TestHandler;
use Monolog\Logger as MonologLogger;
use Shared\Log\Logger;
use Users\Core\UsersCore;
use Users\Services\UserCleanupService;
use Users\Services\UserStateService;
use WP_UnitTestCase;

final class UserCleanupServiceTest extends WP_UnitTestCase
{
    private const string OLD = '2020-01-01 00:00:00';

    private TestHandler $log;

    #[\Override]
    public function set_up(): void
    {
        parent::set_up();
        wp_set_current_user(0);

        $this->log = new TestHandler();
        new \ReflectionProperty(Logger::class, 'channels')
            ->setValue(null, ['Users' => new MonologLogger('Users', [$this->log])]);
    }

    #[\Override]
    public function tear_down(): void
    {
        Logger::reset();
        parent::tear_down();
    }

    private function cleanup(): UserCleanupService
    {
        return \users()->cleanupService();
    }

    private function state(): UserStateService
    {
        return \users()->stateService();
    }

    /** A self-registered subscriber (created as a guest), registered long ago. */
    private function oldSignup(array $args = []): int
    {
        return self::factory()->user->create(['user_registered' => self::OLD, ...$args]);
    }

    public function test_only_old_unactivated_self_registered_subscribers_are_candidates(): void
    {
        $candidate = $this->oldSignup();

        $recent = self::factory()->user->create();

        $activated = $this->oldSignup();
        $this->state()->activate($activated);

        $legacy = $this->oldSignup();
        delete_user_meta($legacy, UserStateService::META_ACTIVATED);

        $editor = $this->oldSignup(['role' => 'editor']);

        $adminMade = $this->oldSignup();
        $this->state()->markAdminCreated($adminMade);

        $found = $this->cleanup()->findInactiveAccounts();

        $this->assertSame([$candidate], $found);
        foreach ([$recent, $activated, $legacy, $editor, $adminMade] as $kept) {
            $this->assertNotContains($kept, $found);
        }
    }

    public function test_batches_take_the_oldest_ids_first(): void
    {
        $ids = [$this->oldSignup(), $this->oldSignup(), $this->oldSignup()];

        $this->assertSame(array_slice($ids, 0, 2), $this->cleanup()->findInactiveAccounts(batchSize: 2));
    }

    public function test_a_user_created_by_an_administrator_is_never_a_candidate(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));

        $id = $this->oldSignup();

        $this->assertFalse($this->state()->isActivated($id));
        $this->assertTrue($this->state()->isAdminCreated($id));
        $this->assertSame([], $this->cleanup()->findInactiveAccounts());
    }

    public function test_a_guest_signup_starts_unactivated_and_unmarked(): void
    {
        $id = self::factory()->user->create();

        $this->assertFalse($this->state()->isActivated($id));
        $this->assertFalse($this->state()->isAdminCreated($id));
    }

    public function test_run_wipes_candidates_and_logs_no_email_or_login(): void
    {
        $id   = $this->oldSignup();
        $user = get_userdata($id);

        $this->cleanup()->runCleanup();

        $this->assertFalse(get_userdata($id));

        $wiped = array_values(array_filter(
            $this->log->getRecords(),
            static fn($r): bool => $r->message === 'Wiped inactive account'
        ));
        $this->assertCount(1, $wiped);
        $this->assertSame($id, $wiped[0]->context['userId']);
        $this->assertSame('inactive_over_2_days', $wiped[0]->context['reason']);

        $logged = json_encode(array_map(static fn($r): array => $r->context, $this->log->getRecords()));
        $this->assertStringNotContainsString($user->user_email, $logged);
        $this->assertStringNotContainsString($user->user_login, $logged);

        $this->assertLockReleased();
    }

    public function test_a_held_lock_stops_a_second_run(): void
    {
        $id = $this->oldSignup();
        $this->insertLock(time() + UserCleanupService::LOCK_TTL);

        $this->cleanup()->runCleanup();

        $this->assertNotFalse(get_userdata($id));
    }

    public function test_a_stale_lock_from_a_dead_run_is_taken_over(): void
    {
        $id = $this->oldSignup();
        $this->insertLock(time() - 1);

        $this->cleanup()->runCleanup();

        $this->assertFalse(get_userdata($id));
        $this->assertLockReleased();
    }

    public function test_a_password_reset_activates_the_account(): void
    {
        $id = self::factory()->user->create();

        do_action('after_password_reset', get_userdata($id), 'Aa1!new-password');

        $this->assertTrue($this->state()->isActivated($id));
    }

    public function test_switching_theme_away_unschedules_the_cleanup(): void
    {
        \users()->ensureCronSchedules();
        $this->assertNotFalse(wp_next_scheduled(UsersCore::CRON_CLEANUP));

        do_action('switch_theme', 'Twenty Twenty-Five', wp_get_theme('twentytwentyfive'), wp_get_theme());

        $this->assertFalse(wp_next_scheduled(UsersCore::CRON_CLEANUP));
    }

    public function test_the_profile_switch_shows_what_the_login_gate_decides(): void
    {
        $load = static fn(mixed $stored, mixed $objectId): mixed => apply_filters(
            'acf/load_value/name=' . UserStateService::META_ACTIVATED,
            $stored,
            $objectId,
            ['name' => UserStateService::META_ACTIVATED]
        );

        $legacy = $this->oldSignup();
        delete_user_meta($legacy, UserStateService::META_ACTIVATED);
        $this->assertSame('1', $load('', "user_{$legacy}"), 'a legacy user shows on, not the default off');

        $pending = self::factory()->user->create();
        $this->assertSame('0', $load('0', "user_{$pending}"));

        $this->assertSame('kept', $load('kept', 42), 'a post is left alone');
    }

    public function test_pure_queries_are_no_discard(): void
    {
        foreach ([
            [UserCleanupService::class, 'findInactiveAccounts'],
            [UserStateService::class, 'isActivated'],
            [UserStateService::class, 'isAdminCreated'],
            [UserStateService::class, 'getModerationStatus'],
        ] as [$class, $method]) {
            $this->assertNotEmpty(
                new \ReflectionMethod($class, $method)->getAttributes(\NoDiscard::class),
                "{$class}::{$method}"
            );
        }
    }

    private function insertLock(int $expires): void
    {
        global $wpdb;
        $wpdb->insert($wpdb->options, [
            'option_name'  => UserCleanupService::LOCK_KEY,
            'option_value' => (string) $expires,
            'autoload'     => 'off',
        ]);
    }

    private function assertLockReleased(): void
    {
        global $wpdb;
        $this->assertNull($wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            UserCleanupService::LOCK_KEY
        )));
    }
}
