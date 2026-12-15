<?php
// File: inc/launchpad/Api/MediaController.php

declare(strict_types=1);

namespace Launchpad\Api;

use Launchpad\Services\MediaService;
use Launchpad\Services\ProfileService;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

final class MediaController extends AbstractPostingController
{
    private const int UPLOAD_RATE_LIMIT_MAX    = 20;
    private const int UPLOAD_RATE_LIMIT_WINDOW = HOUR_IN_SECONDS;

    public function __construct(
        private readonly MediaService $service,
        ProfileService $profileService,
    ) {
        parent::__construct($profileService);
    }

    #[\Override]
    public function registerRoutes(): void
    {
        register_rest_route($this->namespace, '/media', [
            'methods'             => 'POST',
            'callback'            => [$this, 'handleUpload'],
            // Uploads are only ever part of posting an opportunity.
            'permission_callback' => [$this, 'checkCanPostWithNonce'],
        ]);
    }

    public function handleUpload(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $userId = get_current_user_id();

        $rateLimited = $this->applyUploadRateLimit($userId);
        if ($rateLimited !== null) {
            return $rateLimited;
        }

        $files = $request->get_file_params();
        if (empty($files['file'])) {
            return $this->error(__('No file provided.', 'starwishx'), 400, 'no_file');
        }

        $result = $this->service->uploadFile($files['file'], $userId);

        if (is_wp_error($result)) {
            return $this->mapServiceError($result, [
                'file_too_large'    => 413,
                'invalid_mime'      => 415,
                'upload_error'      => 400,
                'attachment_failed' => 500,
            ]);
        }

        return $this->success($result);
    }

    /**
     * Per-user upload rate limit.
     *
     * Caps disk + DB consumption: each successful upload writes a 5 MB-bound
     * file plus posts/postmeta rows that survive the 24h orphan window.
     * Without this ceiling, a leaked App Password (or a runaway client) could
     * exhaust storage faster than `cleanupOrphans` can drain it (50/run).
     */
    private function applyUploadRateLimit(int $userId): ?WP_Error
    {
        return $this->rateLimit(
            'media_upload',
            $userId,
            self::UPLOAD_RATE_LIMIT_MAX,
            self::UPLOAD_RATE_LIMIT_WINDOW,
            __('File upload', 'starwishx')
        );
    }
}
