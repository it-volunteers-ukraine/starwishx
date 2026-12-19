<?php

/**
 * contact/v1/send as the contact form calls it (wp_rest nonce, JSON body):
 * who may call, fields that aren't strings, the honeypot, the per-IP rate
 * limit, and what the visitor is told about delivery. The channels are
 * stand-ins (ChannelDispatcher takes its own list); through the REST server
 * none is enabled here (no ACF options), so a valid message ends at
 * 500 no_channel - past every check.
 *
 * Also: blocked senders, excluded phone countries and the send log; the
 * contact page's template loads the form's assets.
 *
 * File: tests/php/Contact/ContactRestTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Contact;

use Contact\Api\ContactController;
use Contact\Channels\ChannelDispatcher;
use Contact\Channels\ChannelInterface;
use Contact\Core\ContactCore;
use Contact\Dto\ContactMessage;
use Monolog\Handler\TestHandler;
use Monolog\Logger as MonologLogger;
use Monolog\LogRecord;
use Shared\Log\Logger;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

final class ContactRestTest extends WP_UnitTestCase
{
    /** A message every check accepts. */
    private const array VALID = [
        'name'    => 'Olena',
        'email'   => 'olena@example.com',
        'phone'   => '+380501234567',
        'message' => 'Hello',
    ];

    /** Takes what the module logs, in place of the log file. */
    private TestHandler $log;

    #[\Override]
    public function set_up(): void
    {
        parent::set_up();
        wp_set_current_user(0);
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        $this->log = new TestHandler();
        new \ReflectionProperty(Logger::class, 'channels')
            ->setValue(null, ['Contact' => new MonologLogger('Contact', [$this->log])]);

        // Routes register on rest_api_init: a fresh server per test.
        global $wp_rest_server;
        $wp_rest_server = null;
        rest_get_server();
    }

    #[\Override]
    public function tear_down(): void
    {
        global $wp_rest_server;
        $wp_rest_server = null;
        Logger::reset();
        parent::tear_down();
    }

    /**
     * The context of each send logged so far.
     *
     * @return list<array<mixed>>
     */
    private function sends(): array
    {
        $sends = array_filter(
            $this->log->getRecords(),
            static fn (LogRecord $record): bool => $record->message === 'Form submission'
        );
        return array_values(array_map(static fn (LogRecord $record): array => $record->context, $sends));
    }

    /**
     * POST contact/v1/send as the store sends it.
     *
     * @param array<string, mixed> $body
     */
    private function rest(array $body, bool $nonce = true): WP_REST_Response
    {
        $request = new WP_REST_Request('POST', '/contact/v1/send');
        $request->set_header('Content-Type', 'application/json');
        if ($nonce) {
            $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
        }
        $request->set_body((string) wp_json_encode($body));
        return rest_do_request($request);
    }

    /**
     * ContactController::send() with stand-in channels.
     *
     * @param list<ChannelInterface> $channels
     * @param array<string, string>  $params
     */
    private static function send(array $channels, array $params = self::VALID): WP_REST_Response|WP_Error
    {
        $request = new WP_REST_Request('POST', '/contact/v1/send');
        foreach ($params as $key => $value) {
            $request->set_param($key, $value);
        }
        return new ContactController(new ChannelDispatcher($channels))->send($request);
    }

    /** A channel that records what it was given and answers `$result`. */
    private static function channel(true|WP_Error $result, bool $enabled = true): object
    {
        return new readonly class ($result, $enabled) implements ChannelInterface {
            /** @var \ArrayObject<int, ContactMessage> */
            public \ArrayObject $sent;

            public function __construct(private true|WP_Error $result, private bool $enabled)
            {
                $this->sent = new \ArrayObject();
            }

            public function getId(): string
            {
                return 'stand-in';
            }

            public function isEnabled(): bool
            {
                return $this->enabled;
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function send(ContactMessage $message): true|WP_Error
            {
                $this->sent->append($message);
                return $this->result;
            }
        };
    }

    /** The WP error code of a response ('' for a success). */
    private static function code(WP_REST_Response $response): string
    {
        $data = $response->get_data();
        return is_array($data) && is_string($data['code'] ?? null) ? $data['code'] : '';
    }

    public function test_without_the_nonce_nothing_is_sent(): void
    {
        $response = $this->rest(self::VALID, nonce: false);

        $this->assertSame(403, $response->get_status());
        $this->assertSame('rest_cookie_invalid_nonce', self::code($response));
    }

    public function test_a_valid_message_passes_every_check(): void
    {
        $response = $this->rest(self::VALID);

        // No channel is enabled in the test site: the end of the line.
        $this->assertSame(500, $response->get_status());
        $this->assertSame('no_channel', self::code($response));
    }

    public function test_a_field_that_is_not_a_string_is_refused(): void
    {
        // Was cast to "Array" with an "Array to string conversion" warning.
        $response = $this->rest(['name' => ['Olena']] + self::VALID);

        $this->assertSame(422, $response->get_status());
        $this->assertSame('invalid_data', self::code($response));
        $data = $response->get_data();
        $this->assertIsArray($data);
        $this->assertArrayHasKey('name', $data['data']['field_errors'] ?? []);
    }

    public function test_a_name_of_zero_is_a_name(): void
    {
        // empty('0') is true: it used to be refused as a missing field.
        $response = $this->rest(['name' => '0'] + self::VALID);

        $this->assertSame('no_channel', self::code($response));
    }

    public function test_a_filled_honeypot_gets_a_silent_success(): void
    {
        $response = $this->rest(['honeypot' => 'bot'] + self::VALID);

        $this->assertSame(200, $response->get_status());
    }

    public function test_the_fourth_attempt_in_an_hour_is_refused(): void
    {
        // Every attempt counts, valid or not.
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame('invalid_email', self::code($this->rest(['email' => ''] + self::VALID)));
        }

        $limited = $this->rest(self::VALID);

        $this->assertSame(429, $limited->get_status());
        $this->assertSame('rate_limited', self::code($limited));
    }

    public function test_the_channels_get_the_message_sanitised(): void
    {
        $channel = self::channel(true);

        $response = self::send([$channel], ['name' => '  <b>Olena</b> '] + self::VALID);

        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $this->assertSame(200, $response->get_status());
        $this->assertCount(1, $channel->sent);
        $this->assertEquals(
            new ContactMessage(name: 'Olena', email: 'olena@example.com', phone: '+380501234567', message: 'Hello'),
            $channel->sent[0]
        );
    }

    public function test_one_delivered_channel_is_enough(): void
    {
        $failing   = self::channel(new WP_Error('down', 'Down'));
        $delivered = self::channel(true);

        $response = self::send([$failing, $delivered]);

        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $this->assertSame(200, $response->get_status());
    }

    public function test_when_every_channel_fails_the_visitor_is_told(): void
    {
        $response = self::send([self::channel(new WP_Error('down', 'Down'))]);

        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertSame('delivery_failed', $response->get_error_code());
        $this->assertSame(500, $response->get_error_data()['status'] ?? null);
    }

    public function test_with_no_channel_enabled_nothing_is_tried(): void
    {
        $disabled = self::channel(true, enabled: false);

        $response = self::send([$disabled]);

        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertSame('no_channel', $response->get_error_code());
        $this->assertCount(0, $disabled->sent);
    }

    /** @return iterable<string, array{string}> */
    public static function blockedEmails(): iterable
    {
        yield '.ru' => ['scam@example.ru'];
        yield 'upper case' => ['scam@EXAMPLE.RU'];
        yield 'subdomain' => ['scam@mail.example.ru'];
        yield '.su' => ['scam@example.su'];
        yield '.by' => ['scam@example.by'];
        yield '.ir' => ['scam@example.ir'];
        yield '.рф' => ['scam@xn--e1afmkfd.xn--p1ai'];
        yield '.бел' => ['scam@xn--e1afmkfd.xn--90ais'];
    }

    /** @dataProvider blockedEmails */
    public function test_a_blocked_sender_is_dropped_and_told_it_was_sent(string $email): void
    {
        $channel = self::channel(true);

        $blocked = self::send([$channel], ['email' => $email] + self::VALID);
        $this->assertCount(0, $channel->sent);
        $this->assertSame([['result' => 'blocked', 'email' => $email, 'ip' => '127.0.0.1']], $this->sends());

        // The same answer as a message that went out.
        $sent = self::send([$channel]);
        $this->assertCount(1, $channel->sent);
        $this->assertInstanceOf(WP_REST_Response::class, $blocked);
        $this->assertInstanceOf(WP_REST_Response::class, $sent);
        $this->assertSame($sent->get_status(), $blocked->get_status());
        $this->assertSame($sent->get_data(), $blocked->get_data());
    }

    public function test_a_blocked_sender_still_sees_its_mistakes(): void
    {
        $response = self::send([self::channel(true)], ['email' => 'a@example.ru', 'message' => ''] + self::VALID);

        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertSame('invalid_data', $response->get_error_code());
        $this->assertSame([], $this->sends());
    }

    /** @return iterable<string, array{string}> */
    public static function lookalikeEmails(): iterable
    {
        yield 'local part' => ['a.ru@example.com'];
        yield 'second level' => ['a@example.ru.com'];
        yield 'longer ending' => ['a@example.run'];
    }

    /** @dataProvider lookalikeEmails */
    public function test_only_the_ending_of_the_address_blocks(string $email): void
    {
        $channel = self::channel(true);

        $this->assertInstanceOf(
            WP_REST_Response::class,
            self::send([$channel], ['email' => $email] + self::VALID)
        );
        $this->assertCount(1, $channel->sent);
    }

    public function test_a_phone_from_an_excluded_country_is_refused(): void
    {
        if (!class_exists(\libphonenumber\PhoneNumberUtil::class)) {
            $this->markTestSkipped('Needs libphonenumber (ACF Phone Number plugin).');
        }

        $channel = self::channel(true);
        foreach (['+79161234567', '+77011234567'] as $phone) {
            $response = self::send([$channel], ['phone' => $phone] + self::VALID);
            $this->assertInstanceOf(WP_Error::class, $response);
            $this->assertSame('phone_invalid', $response->get_error_code());
        }
        $this->assertCount(0, $channel->sent);
    }

    public function test_every_send_is_logged_with_its_result_email_and_ip(): void
    {
        $down = self::channel(new WP_Error('down', 'Down'));
        $from = ['email' => 'olena@example.com', 'ip' => '127.0.0.1'];

        (void) self::send([$down, self::channel(true)]);
        (void) self::send([$down]);
        (void) self::send([]);

        $this->assertSame([
            ['result' => 'sent'] + $from + ['failures' => ['stand-in']],
            ['result' => 'failed'] + $from + ['failures' => ['stand-in']],
            ['result' => 'no_channel'] + $from,
        ], $this->sends());
    }

    public function test_spam_is_logged_and_cannot_forge_lines(): void
    {
        (void) self::send([], ['honeypot' => 'bot', 'email' => "a@example.com\n[forged]"] + self::VALID);
        (void) self::send([], ['name' => 'https://spam.example'] + self::VALID);

        $sends = $this->sends();
        $this->assertSame(['spam', 'spam'], array_column($sends, 'result'));
        $this->assertStringNotContainsString("\n", (string) $sends[0]['email']);
    }

    public function test_the_contact_page_template_loads_the_form(): void
    {
        // The template lives in templates/: is_page_template('page-contact.php')
        // never matched it, and the form there had no store.
        $pageId = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish']);
        update_post_meta($pageId, '_wp_page_template', 'templates/page-contact.php');
        $otherId = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish']);

        $this->assertFalse($this->loadsTheForm($otherId));
        $this->assertTrue($this->loadsTheForm($pageId));
    }

    /** Does visiting the page enqueue the form's assets in <head>? */
    private function loadsTheForm(int $pageId): bool
    {
        // ContactCore loads them once per request; start each visit afresh.
        new \ReflectionProperty(ContactCore::class, 'assetsLoaded')->setValue(\contact(), false);
        $GLOBALS['wp_scripts'] = null;
        $GLOBALS['wp_styles']  = null;
        \wp_dequeue_script_module('@starwishx/contact');

        $this->go_to((string) get_permalink($pageId));
        \contact()->enqueueAssets();

        return in_array('@starwishx/contact', wp_script_modules()->get_queue(), true);
    }

    public function test_the_phone_widget_is_left_for_the_store_to_load(): void
    {
        $pageId = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish']);
        update_post_meta($pageId, '_wp_page_template', 'templates/page-contact.php');

        $this->assertTrue($this->loadsTheForm($pageId));
        $this->assertFalse(wp_script_is('intl-tel-input', 'enqueued'));
        $this->assertFalse(wp_style_is('intl-tel-input', 'enqueued'));

        $config = wp_interactivity_state('contact')['config'];
        $this->assertSame(\Shared\Build\PhoneInputAssets::urls(), $config['phoneWidget']);
    }
}
