<?php

/**
 * launchpad/v1/media: what an upload that fails is told. Nothing is stored
 * here - a file that passes every check needs a real HTTP upload.
 *
 * File: tests/php/Launchpad/MediaRestTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\Launchpad;

use Launchpad\Services\MediaService;
use Monolog\Handler\TestHandler;
use Monolog\Logger as MonologLogger;
use Shared\Log\Logger;
use WP_REST_Request;
use WP_REST_Response;

final class MediaRestTest extends LaunchpadTestCase
{
    /** Takes what the module logs, in place of the log file. */
    private TestHandler $log;

    #[\Override]
    public function set_up(): void
    {
        parent::set_up();
        $this->log = new TestHandler();
        new \ReflectionProperty(Logger::class, 'channels')
            ->setValue(null, ['Launchpad' => new MonologLogger('Launchpad', [$this->log])]);
    }

    #[\Override]
    public function tear_down(): void
    {
        Logger::reset();
        parent::tear_down();
    }

    /**
     * POST launchpad/v1/media.
     *
     * @param array<string, mixed>|null $file A $_FILES entry's changes.
     */
    private function send(?array $file): WP_REST_Response
    {
        $request = new WP_REST_Request('POST', '/launchpad/v1/media');
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
        $request->set_file_params($file === null ? [] : ['file' => [
            'name'     => 'document.pdf',
            'type'     => 'application/pdf',
            'tmp_name' => '',
            'error'    => UPLOAD_ERR_OK,
            'size'     => 0,
            ...$file,
        ]]);
        return rest_do_request($request);
    }

    /**
     * PHP refuses a file over upload_max_filesize itself, and leaves no temp
     * file. Reading the type of that used to answer "Invalid file type".
     *
     * @return array<string, array{array<string, int>}>
     */
    public static function tooLarge(): array
    {
        return [
            'over PHP\'s limit'   => [['error' => UPLOAD_ERR_INI_SIZE]],
            'over a form\'s'      => [['error' => UPLOAD_ERR_FORM_SIZE]],
            'over the service\'s' => [['size' => MediaService::MAX_SIZE + 1]],
        ];
    }

    /**
     * @dataProvider tooLarge
     * @param array<string, int> $file
     */
    public function test_a_file_that_is_too_large(array $file): void
    {
        $this->contributor();
        $this->assertSame([413, 'file_too_large', []], self::refusal($this->send($file)));
    }

    public function test_an_upload_that_broke_off(): void
    {
        $this->contributor();

        $this->assertSame([400, 'upload_error', []], self::refusal($this->send(['error' => UPLOAD_ERR_PARTIAL])));
        $this->assertTrue($this->log->hasErrorThatContains('Upload failed'));
    }

    public function test_the_content_decides_the_type(): void
    {
        $this->contributor();
        $path = (string) tempnam(sys_get_temp_dir(), 'sw');
        file_put_contents($path, '<?php echo "not a document";');

        $response = $this->send(['tmp_name' => $path, 'size' => filesize($path)]);
        unlink($path);

        $this->assertSame([415, 'invalid_mime', []], self::refusal($response));
    }

    public function test_who_may_upload(): void
    {
        $this->contributor(isComplete: false);
        $this->assertSame([403, 'profile_incomplete', []], self::refusal($this->send(null)));

        $this->contributor();
        $this->assertSame([400, 'no_file', []], self::refusal($this->send(null)));
    }
}
