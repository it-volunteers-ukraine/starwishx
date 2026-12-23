<?php

/**
 * Shared policies and validators: Unicode password rules, the messenger
 * pattern PHP and JS share, RestArg::intRange()'s whole-number check, and the
 * managed-pages version option being autoloaded.
 *
 * File: tests/php/Shared/PoliciesTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Shared;

use Shared\Core\ManagedPage;
use Shared\Policy\MessengerPolicy;
use Shared\Policy\PasswordPolicy;
use Shared\Validation\RestArg;
use WP_Error;
use WP_UnitTestCase;

final class PoliciesTest extends WP_UnitTestCase
{
    /**
     * @return array<string, array{string, true|string}>
     */
    public static function passwords(): array
    {
        return [
            'Cyrillic capital counts as uppercase' => ['Пароль2025!!', true],
            'Latin still passes'                   => ['Correct1Horse!', true],
            'Cyrillic letters are not symbols'     => ['абвгдежзий1A', 'password_too_weak'],
            'Cyrillic without a capital'           => ['пароль2025!!', 'password_too_weak'],
            'no digit'                             => ['ПарольБезЦифр!', 'password_too_weak'],
            '11 Cyrillic characters is too short'  => ['Пароль2025!', 'password_too_short'],
        ];
    }

    /** @dataProvider passwords */
    public function test_password_rules_work_in_any_script(string $password, true|string $expected): void
    {
        $result = PasswordPolicy::validate($password);

        if ($expected === true) {
            $this->assertTrue($result);
            return;
        }
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame($expected, $result->get_error_code());
    }

    public function test_cyrillic_name_in_another_case_is_personal_data(): void
    {
        $user = self::factory()->user->create_and_get(['display_name' => 'Олена']);

        $result = PasswordPolicy::validate('олена2025!!AB', $user);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('password_contains_userdata', $result->get_error_code());
    }

    public function test_messenger_pattern_is_unchanged_and_shared_with_the_client(): void
    {
        $this->assertSame('^@?[a-zA-Z][a-zA-Z0-9_]{4,31}$', MessengerPolicy::PATTERN_SOURCE);
        $this->assertSame(MessengerPolicy::PATTERN_SOURCE, MessengerPolicy::getClientRules()['pattern']);
        $this->assertTrue(MessengerPolicy::validate('@abcde'));
        $this->assertTrue(MessengerPolicy::validate('a' . str_repeat('b', 31)));
        $this->assertInstanceOf(WP_Error::class, MessengerPolicy::validate('abcd'));
        $this->assertInstanceOf(WP_Error::class, MessengerPolicy::validate('a' . str_repeat('b', 32)));
        $this->assertInstanceOf(WP_Error::class, MessengerPolicy::validate('1abcde'));
    }

    /**
     * @return array<string, array{mixed, true|string}>
     */
    public static function intRangeValues(): array
    {
        return [
            'int'              => [5, true],
            'numeric string'   => ['5', true],
            'padded string'    => [' 5', true],
            'decimal string'   => ['1.9', 'invalid_type'],
            'exponent string'  => ['1e1', 'invalid_type'],
            'float'            => [5.0, 'invalid_type'],
            'JSON true'        => [true, 'invalid_type'],
            'array'            => [[5], 'invalid_type'],
            'below range'      => [0, 'out_of_range'],
            'above range'      => ['11', 'out_of_range'],
        ];
    }

    /** @dataProvider intRangeValues */
    public function test_int_range_takes_whole_numbers_only(mixed $value, true|string $expected): void
    {
        $result = (RestArg::intRange(1, 10, 'Per page'))($value);

        if ($expected === true) {
            $this->assertTrue($result);
            return;
        }
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame($expected, $result->get_error_code());
    }

    public function test_managed_pages_version_option_is_autoloaded(): void
    {
        global $wpdb;

        delete_option('sw_managed_pages_version');
        ManagedPage::maybeEnsureAll();

        $autoload = $wpdb->get_var($wpdb->prepare(
            "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s",
            'sw_managed_pages_version'
        ));

        $this->assertContains($autoload, wp_autoload_values_to_autoload());
    }
}
