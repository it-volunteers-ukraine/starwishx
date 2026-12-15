<?php

/**
 * sw_format_date_for_ui(): a stored date has no time and no timezone, so the
 * day shown is the day stored, wherever the site is.
 *
 * File: tests/php/Shared/DateHelpersTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Shared;

use WP_UnitTestCase;

final class DateHelpersTest extends WP_UnitTestCase
{
    /**
     * The parsed date gets the current time. Between them, 14 hours ahead of
     * UTC and 12 behind it, one is on another day whenever the test runs.
     *
     * @return array<string, array{string}>
     */
    public static function timezones(): array
    {
        return ['Kyiv' => ['Europe/Kyiv'], 'ahead' => ['Pacific/Kiritimati'], 'behind' => ['Etc/GMT+12']];
    }

    /** @dataProvider timezones */
    public function test_the_day_shown_is_the_day_stored(string $timezone): void
    {
        update_option('timezone_string', $timezone);

        foreach (['20260901', '2026-09-01', '01/09/2026'] as $stored) {
            $this->assertSame(
                ['display' => '01.09.2026', 'iso' => '2026-09-01'],
                \sw_format_date_for_ui($stored, returnBoth: true),
                $stored
            );
        }
    }

    public function test_what_is_not_a_date_shows_nothing(): void
    {
        $this->assertSame(['', '', ''], array_map(\sw_format_date_for_ui(...), [null, '', '2026-02-31']));
    }
}
