<?php

/**
 * Contact module — REST Controller
 * POST /contact/v1/send
 *
 * Public (guests included), bound to a page load by the wp_rest nonce and
 * limited per client IP. Every field arrives as a string or the request is
 * refused (RestArg::string); values are cut at the form's limits, sanitised,
 * then delivered through every enabled channel (ChannelDispatcher).
 *
 * Senders SenderPolicy blocks get the usual success, but nothing is
 * delivered. Each send is logged with its result, email and IP; typing
 * mistakes and rate-limited requests are not, so a flood can't fill the disk.
 *
 * File: inc/contact/Api/ContactController.php
 */

declare(strict_types=1);

namespace Contact\Api;

use Contact\Channels\ChannelDispatcher;
use Contact\Core\ContactCore;
use Contact\Dto\ContactMessage;
use Contact\Support\SenderPolicy;
use Shared\Core\AbstractApiController;
use Shared\Http\ClientIp;
use Shared\Log\Logger;
use Shared\Policy\EmailPolicy;
use Shared\Policy\PhonePolicy;
use Shared\Sanitize\InputSanitizer;
use Shared\Validation\RestArg;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

final class ContactController extends AbstractApiController
{
    #[\Override]
    protected $namespace = 'contact/v1';

    // Every attempt counts, valid or not: three an hour per IP.
    private const int RATE_LIMIT_MAX    = 3;
    private const int RATE_LIMIT_WINDOW = HOUR_IN_SECONDS;

    public function __construct(
        private readonly ChannelDispatcher $dispatcher = new ChannelDispatcher(),
    ) {}

    #[\Override]
    public function registerRoutes(): void
    {
        $text = static fn (string $label): array => [
            'type'              => 'string',
            'default'           => '',
            'validate_callback' => RestArg::string($label),
        ];

        register_rest_route($this->namespace, '/send', [
            'methods'             => 'POST',
            'callback'            => [$this, 'send'],
            'permission_callback' => [$this, 'checkRestNonce'],
            'args'                => [
                'name'     => $text(__('Name', 'starwishx')),
                'email'    => $text(__('Email', 'starwishx')),
                'phone'    => $text(__('Phone', 'starwishx')),
                'message'  => $text(__('Message', 'starwishx')),
                'honeypot' => $text('honeypot'),
            ],
        ]);
    }

    /**
     * Handle contact form submission.
     */
    public function send(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $ip = ClientIp::resolve();

        $rateLimited = $this->rateLimit(
            'contact',
            $ip,
            self::RATE_LIMIT_MAX,
            self::RATE_LIMIT_WINDOW,
            __('Contact form', 'starwishx')
        );
        if ($rateLimited !== null) {
            return $rateLimited;
        }

        /* ---- Raw input, capped at field limits (log/memory hardening) ---- */
        $rawName  = $this->capped($request, 'name', ContactCore::NAME_MAX_LENGTH);
        $rawEmail = $this->capped($request, 'email', ContactCore::EMAIL_MAX_LENGTH);

        /* ---- Honeypot: silent success to avoid tipping off bots ---- */
        if ($this->capped($request, 'honeypot', 1) !== '') {
            $this->log('spam', $rawEmail, $ip);
            return $this->sent();
        }

        /* ---- Email: RFC 5321/5322 validation ---- */
        if ($rawEmail === '') {
            return $this->invalidEmail();
        }

        $emailResult = EmailPolicy::validate($rawEmail);
        if (is_wp_error($emailResult)) {
            return $this->mapServiceError($emailResult);
        }

        /* ---- Spam: links in name field ---- */
        if (InputSanitizer::containsUrl($rawName)) {
            $this->log('spam', $rawEmail, $ip);
            return $this->error(
                __('Links are not allowed in fields', 'starwishx'),
                422,
                'spam_detected'
            );
        }

        /* ---- Sanitize ---- */
        $name    = $rawName |> InputSanitizer::sanitizeText(...);
        $email   = $rawEmail |> sanitize_email(...);
        $phone   = $this->capped($request, 'phone', ContactCore::PHONE_MAX_LENGTH) |> InputSanitizer::sanitizeText(...);
        $message = $this->capped($request, 'message', ContactCore::MESSAGE_MAX_LENGTH) |> InputSanitizer::sanitizeTextarea(...);

        // sanitize_email can strip a value that passed EmailPolicy to empty
        // (quirky but policy-valid locals). Re-check before we compose a mail
        // header with it.
        if ($email === '') {
            return $this->invalidEmail();
        }

        /* ---- Phone: optional, validated when given ---- */
        if ($phone !== '') {
            $validation = PhonePolicy::validate($phone);
            if (is_wp_error($validation)) {
                return $this->mapServiceError($validation);
            }
            // The widget doesn't offer these countries; a direct request could.
            if (SenderPolicy::isExcludedPhone($phone)) {
                return $this->error(__('Invalid phone number', 'starwishx'), 422, 'phone_invalid');
            }
        }

        /* ---- Required fields ---- */
        if ($name === '' || $message === '') {
            return $this->error(
                __('Please fill in all required fields', 'starwishx'),
                422,
                'invalid_data'
            );
        }

        /* ---- Blocked senders: dropped, and told it was sent ---- */
        if (SenderPolicy::isBlockedEmail($email)) {
            $this->log('blocked', $email, $ip);
            return $this->sent();
        }

        /* ---- Dispatch across enabled channels ---- */
        $result = $this->dispatcher->dispatch(new ContactMessage(
            name:    $name,
            email:   $email,
            phone:   $phone,
            message: $message,
        ));

        if ($result['attempted'] === 0) {
            $this->log('no_channel', $email, $ip);
            return $this->error(
                __('Server error. Please try again later.', 'starwishx'),
                500,
                'no_channel'
            );
        }

        if ($result['succeeded'] === 0) {
            $this->log('failed', $email, $ip, $result['failures']);
            return $this->error(
                __('Server error. Please try again later.', 'starwishx'),
                500,
                'delivery_failed'
            );
        }

        $this->log('sent', $email, $ip, $result['failures']);

        return $this->sent();
    }

    /** The string param `$key` (RestArg::string() let only strings through), cut at `$max` characters. */
    private function capped(WP_REST_Request $request, string $key, int $max): string
    {
        $value = $request->get_param($key);

        return is_string($value) ? mb_substr($value, 0, $max, 'UTF-8') : '';
    }

    /**
     * One log line per send. The email is sanitised here: Logger keeps line
     * breaks, so a raw one could forge lines.
     *
     * @param 'sent'|'failed'|'no_channel'|'blocked'|'spam' $result
     * @param list<string> $failures Ids of the channels that failed.
     */
    private function log(string $result, string $email, string $ip, array $failures = []): void
    {
        $context = ['result' => $result, 'email' => sanitize_email($email), 'ip' => $ip];
        if ($failures !== []) {
            $context['failures'] = $failures;
        }

        match ($result) {
            'failed', 'no_channel' => Logger::warning('Contact', 'Form submission', $context),
            default                => Logger::info('Contact', 'Form submission', $context),
        };
    }

    private function sent(): WP_REST_Response
    {
        return $this->success([
            'message' => __('Message sent successfully!', 'starwishx'),
        ]);
    }

    private function invalidEmail(): WP_Error
    {
        return $this->error(
            __('Please enter a valid email address', 'starwishx'),
            422,
            'invalid_email'
        );
    }
}
