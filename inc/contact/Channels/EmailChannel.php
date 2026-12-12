<?php

/**
 * Email delivery channel for contact form submissions.
 *
 * Recipient: the ACF option `email_link` (the address the site shows), else
 * the WP `admin_email` site option. Plain-text body; Reply-To is the visitor,
 * so answering the mail answers them.
 *
 * File: inc/contact/Channels/EmailChannel.php
 */

declare(strict_types=1);

namespace Contact\Channels;

use Contact\Dto\ContactMessage;
use Shared\Log\Logger;
use WP_Error;

final readonly class EmailChannel implements ChannelInterface
{
    #[\Override]
    public function getId(): string
    {
        return 'email';
    }

    #[\Override]
    public function isEnabled(): bool
    {
        return (bool) sw_get_field('use_email_channel', 'option');
    }

    #[\Override]
    public function isConfigured(): bool
    {
        return $this->resolveRecipient() !== '';
    }

    #[\Override]
    #[\NoDiscard]
    public function send(ContactMessage $message): true|WP_Error
    {
        $to = $this->resolveRecipient();
        if ($to === '') {
            return new WP_Error('email_no_recipient', __('No email recipient configured.', 'starwishx'));
        }

        $subject = sprintf(
            /* translators: %s: sender name */
            __('Message from website by %s', 'starwishx'),
            $message->name
        );

        $body = sprintf(
            "%s: %s\n%s: %s\n%s: %s\n\n%s:\n%s",
            __('Name', 'starwishx'),
            $message->name,
            __('Phone', 'starwishx'),
            $message->phone !== '' ? $message->phone : __('Not specified', 'starwishx'),
            __('Email', 'starwishx'),
            $message->email,
            __('Message', 'starwishx'),
            $message->message
        );

        $headers = [sprintf('Reply-To: %s', $message->email)];

        // wp_mail() reports why it failed through this action, also when an
        // SMTP plugin replaces PHPMailer; listen for this one call only.
        $failure = null;
        $capture = static function (WP_Error $error) use (&$failure): void {
            $failure = $error;
        };
        add_action('wp_mail_failed', $capture);
        try {
            $sent = wp_mail($to, $subject, $body, $headers);
        } finally {
            remove_action('wp_mail_failed', $capture);
        }

        if ($sent) {
            return true;
        }

        Logger::error('Contact', 'Email send failed', [
            'channel' => $this->getId(),
            'error'   => $failure instanceof WP_Error ? $failure->get_error_message() : 'unknown',
        ]);

        return new WP_Error(
            'email_send_failed',
            __('Failed to deliver email.', 'starwishx')
        );
    }

    /** The configured address when it is a valid one, else the site admin's; '' if neither is. */
    private function resolveRecipient(): string
    {
        foreach ([sw_get_field('email_link', 'option'), get_option('admin_email', '')] as $candidate) {
            $email = is_string($candidate) ? sanitize_email($candidate) : '';
            if ($email !== '' && is_email($email)) {
                return $email;
            }
        }

        return '';
    }
}
