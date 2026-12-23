<?php

/**
 * The richer sections of an AI client's news draft: video, FAQ and table of
 * contents. (Text sections: NewsDraftTest; images: NewsImageTest.)
 *
 * File: tests/php/News/NewsContentTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\News;

use News\Services\NewsContentBuilder;
use WP_Error;
use WP_UnitTestCase;

final class NewsContentTest extends WP_UnitTestCase
{
    private const string TOC = 'rank-math/toc-block';

    #[\Override]
    public function set_up(): void
    {
        parent::set_up();
        register_block_type(self::TOC); // Rank Math's; the plugin isn't loaded here
        add_shortcode('sw_test', static fn(): string => 'SHORTCODE-RAN');
    }

    #[\Override]
    public function tear_down(): void
    {
        if (\WP_Block_Type_Registry::get_instance()->is_registered(self::TOC)) {
            unregister_block_type(self::TOC);
        }
        remove_shortcode('sw_test');
        parent::tear_down();
    }

    /** @param array<string, mixed> ...$sections */
    private function build(array ...$sections): string
    {
        $content = (new NewsContentBuilder())->build(array_values($sections));
        $this->assertIsString($content, is_wp_error($content) ? $content->get_error_message() : '');
        return $content;
    }

    /** @param array<string, mixed> ...$sections */
    private function assertRefused(array ...$sections): void
    {
        $this->assertInstanceOf(WP_Error::class, (new NewsContentBuilder())->build(array_values($sections)));
    }

    /** @return array<string, string> */
    private static function heading(string $text, string $type = 'heading'): array
    {
        return ['type' => $type, 'text' => $text];
    }

    /** @dataProvider videoProvider */
    public function test_a_video_is_stored_by_its_id(string $url): void
    {
        $block = parse_blocks($this->build(['type' => 'youtube', 'url' => $url]))[0];

        $this->assertSame('core/embed', $block['blockName']);
        $this->assertSame('https://www.youtube.com/watch?v=qd7negxPWY4', $block['attrs']['url']);
        $this->assertStringContainsString("\nhttps://www.youtube.com/watch?v=qd7negxPWY4\n", $block['innerHTML']);
        $this->assertStringNotContainsString('list=', $block['innerHTML']);
    }

    /** @return array<string, array{string}> */
    public function videoProvider(): array
    {
        return [
            'page'   => ['https://www.youtube.com/watch?v=qd7negxPWY4&list=PL1&t=5s'],
            'mobile' => ['https://m.youtube.com/watch?v=qd7negxPWY4'],
            'short'  => ['https://youtu.be/qd7negxPWY4?si=abc'],
            'shorts' => ['https://youtube.com/shorts/qd7negxPWY4'],
            'player' => ['https://www.youtube.com/embed/qd7negxPWY4'],
        ];
    }

    /** @dataProvider notVideoProvider */
    public function test_other_addresses_are_not_a_video(string $url): void
    {
        $this->assertRefused(['type' => 'youtube', 'url' => $url]);
    }

    /** @return array<string, array{string}> */
    public function notVideoProvider(): array
    {
        return [
            'none'       => [''],
            'channel'    => ['https://www.youtube.com/@starwishx'],
            'other site' => ['https://example.com/?u=https://www.youtube.com/watch?v=qd7negxPWY4'],
            'look-alike' => ['https://notyoutube.com/watch?v=qd7negxPWY4'],
            'vimeo'      => ['https://vimeo.com/76979871'],
            'markup'     => ['<iframe src="https://www.youtube.com/embed/qd7negxPWY4"></iframe>'],
        ];
    }

    public function test_an_faq_becomes_the_theme_block(): void
    {
        $content = $this->build(['type' => 'faq', 'text' => 'Q & A', 'questions' => [
            ['question' => 'Is it "free" -- really?', 'answer' => 'Yes.<br><a href="https://e.com">More</a>'],
            ['question' => 'Who?', 'answer' => 'All.'],
        ]]);
        $block = parse_blocks($content)[0];

        $this->assertSame('starwishx/faq', $block['blockName']);
        $this->assertSame(['title' => 'Q & A'], $block['attrs']);
        $this->assertSame(['starwishx/faq-item', 'starwishx/faq-item'], array_column($block['innerBlocks'], 'blockName'));
        $this->assertSame('Is it "free" -- really?', $block['innerBlocks'][0]['attrs']['question']);
        $this->assertSame('core/paragraph', $block['innerBlocks'][0]['innerBlocks'][0]['blockName']);

        $html = apply_filters('the_content', $content);
        $this->assertSame(2, substr_count($html, '<details'));
        $this->assertStringContainsString('<a href="https://e.com">More</a>', $html);
    }

    public function test_hostile_questions_stay_text(): void
    {
        foreach (['<script>alert(1)</script>', '<!-- wp:latest-posts /-->', '--> <!-- wp:latest-posts /-->', '[sw_test]', '[sw_[sw_test]test]', '&#91;sw_test]', '&lt;img src=x onerror=alert(1)&gt;'] as $text) {
            $content = $this->build(['type' => 'faq', 'text' => "T {$text}", 'questions' => [['question' => "Q {$text}", 'answer' => "A {$text}"]]]);
            $html    = apply_filters('the_content', $content);

            $this->assertCount(1, parse_blocks($content), $text);
            $this->assertCount(1, parse_blocks($content)[0]['innerBlocks'], $text);
            $this->assertStringNotContainsString('SHORTCODE-RAN', $html, $text);
            // Also after the editor has written "&#91;" back as "[".
            $this->assertStringNotContainsString('SHORTCODE-RAN', apply_filters('the_content', str_replace('&#91;', '[', $content)), $text);
            $this->assertDoesNotMatchRegularExpression('/<(script|img)/i', $html, $text);
        }
    }

    public function test_the_contents_link_to_the_headings(): void
    {
        $content = $this->build(
            ['type' => 'table_of_contents'],
            self::heading('Хто може & як?'),
            self::heading('Умови', 'subheading'),
            self::heading('Умови', 'subheading'),
            self::heading('Умови'),
            self::heading('!!!'),
        );
        $toc = parse_blocks($content)[0];

        $this->assertSame(self::TOC, $toc['blockName']);
        $this->assertSame(['Хто може & як?', 'Умови', 'Умови', 'Умови', '!!!'], array_column($toc['attrs']['headings'], 'content'));
        $links = array_column($toc['attrs']['headings'], 'link');
        $this->assertSame(['#хто-може-як', '#умови', '#умови-2', '#умови-3', '#section'], $links);
        foreach ($links as $link) {
            $this->assertStringContainsString("<a href=\"{$link}\">", $toc['innerHTML']);
            $this->assertSame(1, substr_count($content, 'class="wp-block-heading" id="' . substr($link, 1) . '"'));
        }
        $this->assertStringContainsString(
            '<ul><li class=""><a href="#хто-може-як">Хто може &amp; як?</a><ul><li class=""><a href="#умови">Умови</a></li><li class=""><a href="#умови-2">Умови</a></li></ul></li><li class=""><a href="#умови-3">Умови</a></li><li',
            $toc['innerHTML']
        );
    }

    public function test_headings_get_an_id_only_for_the_contents(): void
    {
        $this->assertStringNotContainsString(' id=', $this->build(self::heading('One')));
    }

    public function test_contents_that_would_not_work_are_refused(): void
    {
        $toc = ['type' => 'table_of_contents'];
        $this->assertRefused($toc, self::heading('One'), self::heading('Two'));
        $this->assertRefused($toc, self::heading('One', 'subheading'), self::heading('Two'), self::heading('Three'));
        $this->assertRefused($toc, $toc, self::heading('One'), self::heading('Two'), self::heading('Three'));

        unregister_block_type(self::TOC);
        $this->assertRefused($toc, self::heading('One'), self::heading('Two'), self::heading('Three'));
    }

    public function test_faq_limits(): void
    {
        $item = ['question' => 'Q', 'answer' => 'A'];
        $faq  = ['type' => 'faq', 'questions' => [$item]];
        $this->assertRefused($faq, $faq);
        $this->assertRefused(['type' => 'faq', 'questions' => []]);
        $this->assertRefused(['type' => 'faq', 'questions' => [['question' => 'Q', 'answer' => ' ']]]);
        $this->assertRefused(['type' => 'faq', 'questions' => [['question' => '<b></b>', 'answer' => 'A']]]);
        $this->assertRefused(['type' => 'faq', 'questions' => array_fill(0, NewsContentBuilder::FAQ_MAX_ITEMS + 1, $item)]);
    }
}
