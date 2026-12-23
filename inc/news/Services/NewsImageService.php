<?php

/**
 * Fetches a news post's featured image from an address an AI client gives.
 *
 * The address is not trusted: it must be a public web host (core refuses
 * private and local ones, on every redirect too), and the file is judged by
 * its bytes, not by its name or the server's headers.
 *
 * Fetching and attaching are separate steps, so that a bad image is found
 * before the post is saved.
 *
 * File: inc/news/Services/NewsImageService.php
 */

declare(strict_types=1);

namespace News\Services;

use Shared\Policy\UrlPolicy;
use WP_Error;

final readonly class NewsImageService
{
    public const int MAX_BYTES  = 10 * MB_IN_BYTES;
    public const int MIN_WIDTH  = 400; // smaller ones are icons and avatars
    public const int MAX_PIXELS = 50_000_000; // a small file can unpack to gigabytes

    private const int TIMEOUT = 20;

    /** Type => file extension. No SVG: it can hold scripts. */
    private const array TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** @return string|WP_Error The temporary file; attach() or the caller removes it. */
    #[\NoDiscard]
    public function fetch(string $url): string|WP_Error
    {
        $url = UrlPolicy::validate($url);
        if (is_wp_error($url) || $url === '') {
            return self::invalid('image.url must be the full http(s) address of an image file');
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        $file     = wp_tempnam('news-image');
        $response = wp_safe_remote_get($url, [
            'timeout'             => self::TIMEOUT,
            'stream'              => true,
            'filename'            => $file,
            'limit_response_size' => self::MAX_BYTES + 1, // one more, to tell "too large" from "just fits"
        ]);

        $problem = match (true) {
            is_wp_error($response) => 'image.url could not be downloaded: ' . $response->get_error_message(),
            wp_remote_retrieve_response_code($response) !== 200 => sprintf(
                'image.url could not be downloaded: the server answered %d',
                wp_remote_retrieve_response_code($response)
            ),
            default => self::problem($file),
        };
        if ($problem !== null) {
            wp_delete_file($file);
            return self::invalid($problem);
        }

        return $file;
    }

    /**
     * Moves a fetched file to the media library as the post's featured image.
     *
     * @return int|WP_Error The attachment's id.
     */
    #[\NoDiscard]
    public function attach(string $file, int $postId, string $alt): int|WP_Error
    {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $title = (string) get_post_field('post_title', $postId, 'raw');
        // Named after the post; an address often ends in a random string.
        $name = mb_substr(sanitize_file_name(sanitize_title($title)), 0, 80) ?: "news-{$postId}";
        $id   = media_handle_sideload(
            ['name' => $name . '.' . self::TYPES[wp_get_image_mime($file)], 'tmp_name' => $file],
            $postId,
            null,
            wp_slash(['post_title' => $title, 'post_content' => '', 'post_excerpt' => ''])
        );
        if (is_wp_error($id)) {
            wp_delete_file($file);
            return $id;
        }

        update_post_meta($id, '_wp_attachment_image_alt', wp_slash($alt));
        set_post_thumbnail($postId, $id);

        return $id;
    }

    /** What is wrong with the file, or null. */
    private static function problem(string $file): ?string
    {
        clearstatcache(true, $file);
        if (filesize($file) > self::MAX_BYTES) {
            return 'the image is larger than ' . self::MAX_BYTES / MB_IN_BYTES . ' MB';
        }

        if (!isset(self::TYPES[wp_get_image_mime($file)])) {
            return 'image.url is not a JPEG, PNG or WebP file; give the address of the image itself, not of the page it is on';
        }

        [$width, $height] = wp_getimagesize($file) ?: [0, 0];
        if ($width < self::MIN_WIDTH) {
            return sprintf('the image is %d px wide; it must be at least %d px', $width, self::MIN_WIDTH);
        }

        return $width * $height > self::MAX_PIXELS ? "the image is too large ({$width}x{$height} px)" : null;
    }

    private static function invalid(string $reason): WP_Error
    {
        return new WP_Error('invalid_image', "Nothing was saved: {$reason}. Use another image, or leave image out and tell the user.");
    }
}
