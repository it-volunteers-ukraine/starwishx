<?php
// File: inc/launchpad/Services/MediaService.php
declare(strict_types=1);

namespace Launchpad\Services;

use Shared\Log\Logger;
use WP_Error;

final readonly class MediaService
{
    private const array ALLOWED_MIMES = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    /** Upload cap; OpportunitiesPanel hydrates it as uploadMaxBytes for the form's check. */
    public const int MAX_SIZE = 5 * 1024 * 1024; // 5MB

    /**
     * Handle the file upload securely.
     *
     * @param array{name: string, tmp_name: string, size: int, error: int} $file A $_FILES entry.
     */
    #[\NoDiscard]
    public function uploadFile(array $file, int $userId): array|WP_Error
    {
        // 1. Basic Validation. PHP's own verdict first: an upload it refused
        // has no temp file to look at, and a size of 0.
        $isTooLarge = in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            || $file['size'] > self::MAX_SIZE;
        if ($isTooLarge) {
            return new WP_Error('file_too_large', __('File is too large. Max 5MB.', 'starwishx'));
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            Logger::error('Launchpad', 'Upload failed', ['php_error' => $file['error']]);

            return new WP_Error('upload_error', __('Could not save the file. Please try again.', 'starwishx'));
        }

        // 2. Strict MIME Validation (Magic Bytes)
        $realMime = new \finfo(FILEINFO_MIME_TYPE)->file($file['tmp_name']);

        if (!in_array($realMime, self::ALLOWED_MIMES, true)) {
            return new WP_Error('invalid_mime', __('Invalid file type. Only PDF and DOC/DOCX allowed.', 'starwishx'));
        }

        // 3. Prepare for WordPress Core Upload
        if (!function_exists('media_handle_sideload')) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
        }

        // 4. Handle Upload
        $upload_overrides = ['test_form' => false];
        $movefile = wp_handle_upload($file, $upload_overrides);

        if (isset($movefile['error'])) {
            return new WP_Error('upload_error', $movefile['error']);
        }

        // 5. Create Attachment Record
        // basename() neutralizes path traversal; sanitize_text_field strips
        // control chars / tags so the value is safe to echo back to the client
        // and embed in the response body.
        $filename = $file['name']
            |> basename(...)
            |> (static fn(string $name): string => preg_replace('/\.[^.]+$/', '', $name))
            |> sanitize_text_field(...);
        $attachment = [
            'guid'           => $movefile['url'],
            'post_mime_type' => $movefile['type'],
            'post_title'     => $filename,
            'post_content'   => '',
            'post_status'    => 'inherit',
            'post_author'    => $userId, // Crucial for ownership checks later
        ];

        $attach_id = wp_insert_attachment($attachment, $movefile['file'], 0, true);

        if (is_wp_error($attach_id)) {
            // Nothing points to the file now, and core's error carries raw SQL.
            wp_delete_file($movefile['file']);
            Logger::error('Launchpad', 'Attachment not saved', ['error' => $attach_id->get_error_message()]);

            return new WP_Error('attachment_failed', __('Could not save the file. Please try again.', 'starwishx'));
        }

        // 6. Generate Meta
        $attach_data = wp_generate_attachment_metadata($attach_id, $movefile['file']);
        wp_update_attachment_metadata($attach_id, $attach_data);

        // 7. Security & Cleanup Tags
        // Tag as temporary so Cron can clean it if not claimed
        update_post_meta($attach_id, '_launchpad_temp_upload', time());
        // Explicitly tag owner for double-verification
        update_post_meta($attach_id, '_launchpad_uploaded_by', $userId);

        return [
            'id'   => $attach_id,
            'url'  => $movefile['url'],
            'name' => $filename,
            'size' => size_format($file['size'], 2),
        ];
    }

    /**
     * Cron Job Handler: Delete orphans older than 24 hours.
     */
    public function cleanupOrphans(): void
    {
        $query = new \WP_Query([
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'posts_per_page' => 50,
            'fields'         => 'ids',
            'meta_query'     => [
                [
                    'key'     => '_launchpad_temp_upload',
                    'value'   => time() - DAY_IN_SECONDS, // Older than 24h
                    'compare' => '<',
                    'type'    => 'NUMERIC',
                ],
            ],
        ]);

        foreach ($query->posts as $attach_id) {
            wp_delete_attachment($attach_id, true);
        }
    }
}
