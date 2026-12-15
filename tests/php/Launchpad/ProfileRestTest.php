<?php

/**
 * launchpad/v1/profile: an email that isn't a string, and text kept as
 * typed.
 *
 * File: tests/php/Launchpad/ProfileRestTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Launchpad;

final class ProfileRestTest extends LaunchpadTestCase
{
    /** @return array<string, array{mixed}> */
    public static function badEmails(): array
    {
        return ['an array' => [['a@example.org']], 'empty' => [''], 'no address' => ['olena']];
    }

    /** @dataProvider badEmails */
    public function test_an_email_that_is_not_one_is_refused(mixed $email): void
    {
        $userId = $this->contributor();
        $before = get_userdata($userId)->user_email;

        $response = $this->rest('POST', 'profile/email', ['email' => $email, 'password' => 'password']);

        $this->assertSame([422, 'invalid_data', ['email']], self::refusal($response));
        $this->assertSame($before, get_userdata($userId)->user_email);
    }

    public function test_text_is_kept_as_typed(): void
    {
        $userId = $this->contributor();
        $text = 'I work with C:\new and \n, "quoted"';

        $response = $this->rest('POST', 'profile', [
            'description'  => $text,
            'organization' => 'AT\T',
        ]);

        $this->assertSame(200, $response->get_status());
        $this->assertSame($text, get_user_meta($userId, 'description', true));
        $this->assertSame('AT\T', get_user_meta($userId, 'organization', true));
    }
}
