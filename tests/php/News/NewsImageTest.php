<?php

/**
 * The featured image of an AI client's news draft: what may be fetched, and
 * that a bad image leaves neither a post nor a file. No request leaves the
 * computer: pre_http_request answers with a local file.
 *
 * File: tests/php/News/NewsImageTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\News;

use News\Services\NewsDraftService;
use News\Services\NewsImageService;
use WP_Error;
use WP_UnitTestCase;

final class NewsImageTest extends WP_UnitTestCase
{
    /** @var list<string> Temporary files the service asked for. */
    private array $files = [];

    /** @var list<array<string, mixed>> The arguments of each request. */
    private array $requests = [];

    #[\Override]
    public function set_up(): void
    {
        parent::set_up();
        register_post_type('news', ['public' => true, 'supports' => ['title', 'editor', 'excerpt', 'thumbnail']]);
        register_taxonomy('category-oportunities', 'news', ['hierarchical' => true]);
        self::factory()->term->create(['taxonomy' => 'category-oportunities', 'slug' => 'support']);
        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
    }

    #[\Override]
    public function tear_down(): void
    {
        $this->remove_added_uploads();
        parent::tear_down();
    }

    private function serve(string $body, int $status = 200): void
    {
        add_filter('pre_http_request', function (mixed $pre, array $args) use ($body, $status): array {
            $this->files[]    = $args['filename'];
            $this->requests[] = $args;
            file_put_contents($args['filename'], substr($body, 0, $args['limit_response_size']));
            return ['headers' => [], 'body' => '', 'response' => ['code' => $status, 'message' => ''], 'cookies' => [], 'filename' => $args['filename']];
        }, 10, 2);
    }

    private static function image(int $width, int $height, string $type = 'png'): string
    {
        $image = imagecreate($width, $height);
        imagecolorallocate($image, 20, 40, 200);
        ob_start();
        ('image' . $type)($image);
        return (string) ob_get_clean();
    }

    private function create(string $url = 'https://example.com/a/IMG_1.php?size=big', string $alt = 'A "blue\\" square'): int|WP_Error
    {
        return (new NewsDraftService())->create([
            'title'    => 'Open call',
            'category' => 'support',
            'excerpt'  => 'Short.',
            'sections' => [['type' => 'paragraph', 'text' => 'Applications are open.']],
            'image'    => ['url' => $url, 'alt' => $alt],
        ]);
    }

    private function assertNothingLeft(int|WP_Error $result, string $code = 'invalid_image'): void
    {
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame($code, $result->get_error_code());
        $this->assertSame([], get_posts(['post_type' => ['news', 'attachment'], 'post_status' => 'any']));
        foreach ($this->files as $file) {
            $this->assertFileDoesNotExist($file);
        }
    }

    public function test_the_image_becomes_the_featured_one(): void
    {
        $this->serve(self::image(1200, 630, 'jpeg'));
        $id = $this->create();
        $this->assertIsInt($id, is_wp_error($id) ? $id->get_error_message() : '');

        $image = get_post(get_post_thumbnail_id($id));
        $this->assertSame('image/jpeg', $image->post_mime_type);
        $this->assertSame($id, $image->post_parent);
        $this->assertSame('Open call', $image->post_title);
        $this->assertSame('A "blue\\" square', get_post_meta($image->ID, '_wp_attachment_image_alt', true));
        // The name and extension are ours, not the address's.
        $this->assertStringEndsWith('/open-call.jpg', (string) get_attached_file($image->ID));
        $this->assertFileDoesNotExist($this->files[0]);
        $this->assertTrue($this->requests[0]['reject_unsafe_urls']);
    }

    /** @dataProvider badFileProvider */
    public function test_a_bad_file_leaves_nothing(string $kind): void
    {
        $this->serve(match ($kind) {
            'page'      => '<!doctype html><img src="x.png">',
            'svg'       => '<svg xmlns="http://www.w3.org/2000/svg" width="900" height="900"><script>alert(1)</script></svg>',
            'gif'       => self::image(900, 900, 'gif'),
            'empty'     => '',
            'icon'      => self::image(NewsImageService::MIN_WIDTH - 1, 300),
            'too large' => str_pad(self::image(900, 900), NewsImageService::MAX_BYTES + 100, "\0"),
            // A real header that claims 60000 x 60000 px.
            'bomb'      => substr_replace(self::image(900, 900), pack('NN', 60_000, 60_000), 16, 8),
        });

        $this->assertNothingLeft($this->create());
        $this->assertCount(1, $this->files);
    }

    /** @return array<string, array{string}> */
    public function badFileProvider(): array
    {
        $kinds = ['page', 'svg', 'gif', 'empty', 'icon', 'too large', 'bomb'];
        return array_combine($kinds, array_map(static fn(string $kind): array => [$kind], $kinds));
    }

    public function test_an_error_page_is_not_an_image(): void
    {
        $this->serve(self::image(900, 900), 404);
        $this->assertNothingLeft($this->create());
    }

    /**
     * @dataProvider addressProvider
     */
    public function test_only_public_web_addresses_are_asked(string $url): void
    {
        $this->assertNothingLeft($this->create($url));
    }

    /** @return array<string, array{string}> */
    public function addressProvider(): array
    {
        return [
            'none'          => [''],
            'file'          => ['file:///C:/Windows/win.ini'],
            'data'          => ['data:image/png;base64,AAAA'],
            'loopback'      => ['http://127.0.0.1/a.png'],
            'loopback name' => ['http://localhost/a.png'],
            'metadata'      => ['http://169.254.169.254/latest'],
            'login'         => ['https://user:pass@example.com/a.png'],
        ];
    }

    public function test_an_image_needs_a_description(): void
    {
        $this->serve(self::image(900, 900));
        $this->assertNothingLeft($this->create(alt: ' '), 'invalid_data');
        $this->assertSame([], $this->files, 'Asked for before the text was checked');
    }

    public function test_a_failed_upload_leaves_nothing(): void
    {
        $this->serve(self::image(900, 900));
        add_filter('wp_handle_sideload_prefilter', static fn(array $file): array => [...$file, 'error' => 'Disk full']);

        $this->assertNothingLeft($this->create());
    }

    /** @param array<string, mixed> $image */
    private function createWithInline(array $image = []): int|WP_Error
    {
        return (new NewsDraftService())->create([
            'title'    => 'Open call',
            'category' => 'support',
            'excerpt'  => 'Short.',
            'image'    => ['url' => 'https://example.com/main.png', 'alt' => 'Main'],
            'sections' => [
                ['type' => 'paragraph', 'text' => 'Applications are open.'],
                ['type' => 'image', 'image' => ['url' => 'https://example.com/b.png', 'alt' => 'A "b" [gallery]', 'caption' => 'Photo: <em>NN</em>', ...$image]],
            ],
        ]);
    }

    public function test_an_image_in_the_text_becomes_an_image_block(): void
    {
        $this->serve(self::image(1400, 700));
        $id = $this->createWithInline();
        $this->assertIsInt($id, is_wp_error($id) ? $id->get_error_message() : '');

        $content = get_post($id)->post_content;
        $blocks  = array_values(array_filter(parse_blocks($content), static fn(array $b): bool => $b['blockName'] === 'core/image'));
        $this->assertCount(1, $blocks);
        $imageId = $blocks[0]['attrs']['id'];
        $this->assertNotSame(get_post_thumbnail_id($id), $imageId);
        $this->assertSame($id, get_post($imageId)->post_parent);
        $this->assertStringContainsString(
            '<img src="' . wp_get_attachment_image_url($imageId, 'large') . '" alt="A &quot;b&quot;" class="wp-image-' . $imageId . '"/><figcaption class="wp-element-caption">Photo: <em>NN</em></figcaption>',
            $content
        );
    }

    public function test_a_bad_image_in_the_text_removes_the_good_one_too(): void
    {
        $this->serve(self::image(900, 900));
        $this->assertNothingLeft($this->createWithInline(['url' => 'http://127.0.0.1/b.png']));
        $this->assertCount(1, $this->files, 'The first image was fetched');
    }

    public function test_the_text_is_checked_before_any_image_is_fetched(): void
    {
        $this->serve(self::image(900, 900));
        $this->assertNothingLeft($this->createWithInline(['alt' => '']), 'invalid_data');
        $this->assertSame([], $this->files);
    }

    public function test_a_gallery_holds_its_images_in_order(): void
    {
        $this->serve(self::image(900, 600));
        $images = array_map(static fn(string $alt): array => ['url' => 'https://example.com/x.png', 'alt' => $alt], ['One', 'Two', 'Three']);
        $create = static fn(array $images): int|WP_Error => (new NewsDraftService())->create([
            'title'    => 'Open call',
            'category' => 'support',
            'excerpt'  => 'Short.',
            'sections' => [['type' => 'gallery', 'images' => $images]],
        ]);

        $this->assertNothingLeft($create([$images[0]]), 'invalid_data');
        $this->assertNothingLeft($create(array_fill(0, 11, $images[0])), 'invalid_data');
        $this->assertSame([], $this->files);

        $id = $create($images);
        $this->assertIsInt($id, is_wp_error($id) ? $id->get_error_message() : '');
        $gallery = parse_blocks(get_post($id)->post_content)[0];
        $this->assertSame('core/gallery', $gallery['blockName']);
        $this->assertCount(3, array_unique(array_column(array_column($gallery['innerBlocks'], 'attrs'), 'id')));
        foreach (['One', 'Two', 'Three'] as $position => $alt) {
            $this->assertStringContainsString("alt=\"{$alt}\"", $gallery['innerBlocks'][$position]['innerHTML']);
        }
    }
}
