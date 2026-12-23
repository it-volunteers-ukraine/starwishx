<?php

/**
 * Imports a news post's image from an address an AI client gives.
 *
 * The address is not trusted: it must be a public web host (core refuses
 * private and local ones, on every redirect too), and the file is judged by
 * its bytes, not by its name or the server's headers.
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

    /**
     * @param string $title The post's title; the file is named after it.
     * @param string $path  Where the image is in the input, for the error message.
     * @return int|WP_Error The attachment's id.
     */
    #[\NoDiscard]
    public function import(string $url, string $alt, string $title, string $path): int|WP_Error
    {
        $url = UrlPolicy::validate($url);
        if (is_wp_error($url) || $url === '') {
            return self::invalid("{$path}.url must be the full http(s) address of an image file");
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $file = wp_tempnam('news-image');
        try {
            $problem = self::download($url, $file) ?? self::problem($file);
            if ($problem !== null) {
                return self::invalid("{$path}.url {$problem}");
            }

            // An address often ends in a random string, so the name is ours.
            $name = mb_substr(sanitize_file_name(sanitize_title($title)), 0, 80) ?: 'news';
            $id   = media_handle_sideload(
                ['name' => $name . '.' . self::TYPES[wp_get_image_mime($file)], 'tmp_name' => $file],
                0,
                null,
                wp_slash(['post_title' => $title, 'post_content' => '', 'post_excerpt' => ''])
            );
        } finally {
            if (file_exists($file)) {
                wp_delete_file($file);
            }
        }
        if (is_wp_error($id)) {
            return self::invalid("{$path} could not be saved: " . $id->get_error_message());
        }

        update_post_meta($id, '_wp_attachment_image_alt', wp_slash($alt));

        return $id;
    }

    /** Writes the address's content to the file; what went wrong, or null. */
    private static function download(string $url, string $file): ?string
    {
        $response = wp_safe_remote_get($url, [
            'timeout'             => self::TIMEOUT,
            'stream'              => true,
            'filename'            => $file,
            'limit_response_size' => self::MAX_BYTES + 1, // one more, to tell "too large" from "just fits"
        ]);
        if (is_wp_error($response)) {
            return 'could not be downloaded: ' . $response->get_error_message();
        }

        $code = wp_remote_retrieve_response_code($response);

        return $code === 200 ? null : "could not be downloaded: the server answered {$code}";
    }

    /** What is wrong with the file, or null. */
    private static function problem(string $file): ?string
    {
        clearstatcache(true, $file);
        if (filesize($file) > self::MAX_BYTES) {
            return 'is larger than ' . self::MAX_BYTES / MB_IN_BYTES . ' MB';
        }

        if (!isset(self::TYPES[wp_get_image_mime($file)])) {
            return 'is not a JPEG, PNG or WebP file; give the address of the image itself, not of the page it is on';
        }

        [$width, $height] = wp_getimagesize($file) ?: [0, 0];
        if ($width < self::MIN_WIDTH) {
            return sprintf('is %d px wide; it must be at least %d px', $width, self::MIN_WIDTH);
        }

        return $width * $height > self::MAX_PIXELS ? "is too large ({$width}x{$height} px)" : null;
    }

    private static function invalid(string $reason): WP_Error
    {
        return new WP_Error('invalid_image', "Nothing was saved: {$reason}. Use another image, or leave this one out and tell the user.");
    }
}
