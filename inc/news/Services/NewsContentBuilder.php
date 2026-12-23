<?php

/**
 * Turns the simple sections an AI client sends into the block markup of a
 * news post, as the block editor itself would save it (any difference shows
 * there as "this block contains unexpected content").
 *
 * Nothing in the input is trusted:
 *   - the markup is built here. Text keeps links, bold, italic and line
 *     breaks only. An editor may save raw HTML in WordPress, so core would
 *     not filter it;
 *   - block comments and shortcodes in the text are removed or escaped;
 *   - a video is an id on YouTube, not an address to embed.
 *
 * Images take two steps, as they are slow to fetch: build() without ids checks
 * everything else, then the caller imports them and builds again.
 *
 * File: inc/news/Services/NewsContentBuilder.php
 */

declare(strict_types=1);

namespace News\Services;

use Blocks\Support\VideoEmbed;
use Shared\Policy\UrlPolicy;
use WP_Block_Type_Registry;
use WP_Error;

final readonly class NewsContentBuilder
{
    public const int TEXT_MAX_LENGTH     = 3000;
    public const int QUESTION_MAX_LENGTH = 200;
    public const int ALT_MAX_LENGTH      = 200;
    public const int CAPTION_MAX_LENGTH  = 300;
    public const int SECTIONS_MAX_ITEMS  = 100;
    public const int LIST_MAX_ITEMS      = 50;
    public const int FAQ_MAX_ITEMS       = 20;
    public const int IMAGES_MAX_ITEMS    = 10;
    public const int GALLERY_MIN_ITEMS   = 2;
    public const int TOC_MIN_HEADINGS    = 3;

    /** The section types that hold `items`. */
    private const array LIST_TYPES = ['list', 'numbered_list'];
    /** The heading types, by level. */
    private const array HEADING_TYPES = ['heading' => 2, 'subheading' => 3];

    private const array TEXT_TYPES = ['paragraph', 'heading', 'subheading', 'quote', ...self::LIST_TYPES];
    public const array SECTION_TYPES = [
        ...self::TEXT_TYPES,
        'image', 'gallery', 'youtube', 'faq', 'table_of_contents',
    ];

    private const string FAQ_BLOCK = 'starwishx/faq';
    private const string TOC_BLOCK = 'rank-math/toc-block';
    private const string TOC_TITLE = 'Зміст'; // content, like the headings: news is in Ukrainian

    private const array INLINE_TAGS = ['a' => ['href' => true], 'strong' => [], 'em' => [], 'br' => []];
    private const array LINK_PROTOCOLS = ['http', 'https', 'mailto'];

    /**
     * The post's block markup: the sections, then the source link.
     *
     * @param list<array<string, mixed>> $sections
     * @param array<string, int>         $imageIds Attachment ids by the paths of images().
     */
    #[\NoDiscard]
    public function build(array $sections, string $sourceUrl = '', array $imageIds = []): string|WP_Error
    {
        $count = count($sections);
        if ($count === 0 || $count > self::SECTIONS_MAX_ITEMS) {
            return self::invalid(sprintf('sections must hold 1 to %d items', self::SECTIONS_MAX_ITEMS));
        }

        $types = array_count_values(array_column($sections, 'type'));
        if (count(self::images($sections)) > self::IMAGES_MAX_ITEMS) {
            return self::invalid(sprintf('sections may hold at most %d images, those in galleries included', self::IMAGES_MAX_ITEMS));
        }
        // Search engines take one FAQ per page, Rank Math one table of contents.
        foreach (['faq', 'table_of_contents'] as $single) {
            if (($types[$single] ?? 0) > 1) {
                return self::invalid("sections may hold only one {$single}");
            }
        }

        // Ids only for a table of contents to link to, as in the editor.
        $headings = isset($types['table_of_contents']) ? self::headings($sections) : [];

        $blocks = [];
        foreach ($sections as $index => $section) {
            $path  = "sections[{$index}]";
            $block = match ($section['type'] ?? '') {
                'image'             => $this->image($section['image'] ?? [], $imageIds, "{$path}.image"),
                'gallery'           => $this->gallery($section['images'] ?? [], $imageIds, "{$path}.images"),
                'youtube'           => $this->youtube($section['url'] ?? '', $path),
                'faq'               => $this->faq($section, $path),
                'table_of_contents' => $this->tableOfContents($headings, $path),
                default             => $this->text($section, $path, $headings[$index]['anchor'] ?? ''),
            };
            if (is_wp_error($block)) {
                return $block;
            }
            $blocks[] = $block;
        }

        $url = UrlPolicy::validate($sourceUrl);
        if (is_wp_error($url)) {
            return self::invalid('source_url must be a full http(s) address; leave it out if the text has none');
        }
        if ($url !== '') {
            $blocks[] = self::paragraph(sprintf(
                '%s: <a href="%s">%s</a>',
                esc_html__('Source', 'starwishx'),
                esc_url($url),
                esc_html((string) wp_parse_url($url, PHP_URL_HOST))
            ));
        }

        return implode("\n\n", $blocks);
    }

    /**
     * Every image in the sections, by its path in the input.
     *
     * @param list<array<string, mixed>> $sections
     * @return array<string, array<string, mixed>>
     */
    public static function images(array $sections): array
    {
        $images = [];
        foreach ($sections as $index => $section) {
            $type = $section['type'] ?? '';
            if ($type === 'image') {
                $images["sections[{$index}].image"] = $section['image'] ?? [];
            }
            foreach ($type === 'gallery' ? $section['images'] ?? [] : [] as $position => $image) {
                $images["sections[{$index}].images[{$position}]"] = $image;
            }
        }

        return $images;
    }

    /**
     * An image's description, for an attribute.
     *
     * @param array<string, mixed> $image
     */
    public static function alt(array $image, string $path): string|WP_Error
    {
        $alt = self::plainText($image['alt'] ?? '');

        return $alt === '' || mb_strlen($alt) > self::ALT_MAX_LENGTH
            ? self::invalid(sprintf('%s.alt must be 1 to %d characters of plain text', $path, self::ALT_MAX_LENGTH))
            : $alt;
    }

    /**
     * A section of text: paragraph, heading, quote or list.
     *
     * @param array<string, mixed> $section
     * @param string $path Where it is in the input, for the error message.
     */
    private function text(array $section, string $path, string $anchor): string|WP_Error
    {
        $type = $section['type'] ?? '';
        if (!in_array($type, self::TEXT_TYPES, true)) {
            return self::invalid("{$path}.type must be one of: " . implode(', ', self::SECTION_TYPES));
        }

        $isList = in_array($type, self::LIST_TYPES, true);
        $texts  = $isList ? $section['items'] ?? [] : [$section['text'] ?? ''];
        if ($isList && (!$texts || count($texts) > self::LIST_MAX_ITEMS)) {
            return self::invalid(sprintf('%s.items must hold 1 to %d items', $path, self::LIST_MAX_ITEMS));
        }

        $clean = array_map(self::inlineHtml(...), $texts);
        foreach ($clean as $html) {
            if (!self::fits($html, self::TEXT_MAX_LENGTH)) {
                return self::invalid(sprintf(
                    '%s.%s must be 1 to %d characters of text%s',
                    $path,
                    $isList ? 'items: each one' : 'text',
                    self::TEXT_MAX_LENGTH,
                    $isList ? '' : '; split a longer one into several sections'
                ));
            }
        }

        return match ($type) {
            'paragraph'     => self::paragraph($clean[0]),
            'heading',
            'subheading'    => self::heading($clean[0], self::HEADING_TYPES[$type], $anchor),
            'quote'         => self::wrap(
                'core/quote',
                '<blockquote class="wp-block-quote">' . self::paragraph($clean[0]) . '</blockquote>'
            ),
            'list'          => self::listing($clean, 'ul'),
            'numbered_list' => self::listing($clean, 'ol', ['ordered' => true]),
        };
    }

    /**
     * @param list<array<string, mixed>> $images
     * @param array<string, int>         $imageIds
     */
    private function gallery(array $images, array $imageIds, string $path): string|WP_Error
    {
        if (count($images) < self::GALLERY_MIN_ITEMS) {
            return self::invalid(sprintf('%s must hold at least %d images; use an image section for one', $path, self::GALLERY_MIN_ITEMS));
        }

        $blocks = [];
        foreach ($images as $position => $image) {
            $block = $this->image($image, $imageIds, "{$path}[{$position}]");
            if (is_wp_error($block)) {
                return $block;
            }
            $blocks[] = $block;
        }

        return self::wrap(
            'core/gallery',
            '<figure class="wp-block-gallery has-nested-images columns-default is-cropped">' . implode("\n\n", $blocks) . '</figure>',
            ['linkTo' => 'none']
        );
    }

    /**
     * @param array<string, mixed> $image
     * @param array<string, int>   $imageIds
     */
    private function image(array $image, array $imageIds, string $path): string|WP_Error
    {
        $id  = $imageIds[$path] ?? 0;
        $alt = self::alt($image, $path);
        if (is_wp_error($alt)) {
            return $alt;
        }
        $caption = self::inlineHtml($image['caption'] ?? '');
        if ($caption !== '' && !self::fits($caption, self::CAPTION_MAX_LENGTH)) {
            return self::invalid(sprintf('%s.caption must be at most %d characters', $path, self::CAPTION_MAX_LENGTH));
        }

        return self::wrap(
            'core/image',
            sprintf(
                '<figure class="wp-block-image size-large"><img src="%s" alt="%s" class="wp-image-%d"/>%s</figure>',
                esc_url((string) wp_get_attachment_image_url($id, 'large')),
                self::escapeBrackets(esc_attr($alt)),
                $id,
                $caption === '' ? '' : "<figcaption class=\"wp-element-caption\">{$caption}</figcaption>"
            ),
            ['id' => $id, 'sizeSlug' => 'large', 'linkDestination' => 'none']
        );
    }

    private function youtube(string $url, string $path): string|WP_Error
    {
        // Checked first: VideoEmbed finds an address anywhere in a text.
        $valid = UrlPolicy::validate($url);
        $host  = is_wp_error($valid) ? '' : (string) wp_parse_url($valid, PHP_URL_HOST);
        $embed = preg_match('/^(?:(?:www\.|m\.)?youtube(?:-nocookie)?\.com|youtu\.be)$/', $host)
            ? (string) VideoEmbed::fromInput($valid)
            : '';
        if (!preg_match('#^https://www\.youtube\.com/embed/([\w-]{11})$#', $embed, $match)) {
            return self::invalid("{$path}.url must be the address of one YouTube video, not of a channel or a playlist");
        }

        $watch = 'https://www.youtube.com/watch?v=' . $match[1];
        $ratio = 'wp-embed-aspect-16-9 wp-has-aspect-ratio';

        return self::wrap(
            'core/embed',
            "<figure class=\"wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube {$ratio}\"><div class=\"wp-block-embed__wrapper\">\n{$watch}\n</div></figure>",
            ['url' => $watch, 'type' => 'video', 'providerNameSlug' => 'youtube', 'responsive' => true, 'className' => $ratio]
        );
    }

    /**
     * The theme's FAQ block. Its FAQPage data for search engines is added by
     * Blocks\Support\FaqSchema.
     *
     * @param array<string, mixed> $section
     */
    private function faq(array $section, string $path): string|WP_Error
    {
        $questions = $section['questions'] ?? [];
        if (!$questions || count($questions) > self::FAQ_MAX_ITEMS) {
            return self::invalid(sprintf('%s.questions must hold 1 to %d items', $path, self::FAQ_MAX_ITEMS));
        }
        $title = self::plainText($section['text'] ?? '');
        if (mb_strlen($title) > self::QUESTION_MAX_LENGTH) {
            return self::invalid(sprintf('%s.text must be at most %d characters', $path, self::QUESTION_MAX_LENGTH));
        }

        $items = [];
        foreach ($questions as $index => $item) {
            $question = self::plainText($item['question'] ?? '');
            $answer   = self::inlineHtml($item['answer'] ?? '');
            if ($question === '' || mb_strlen($question) > self::QUESTION_MAX_LENGTH || !self::fits($answer, self::TEXT_MAX_LENGTH)) {
                return self::invalid(sprintf(
                    '%s.questions[%d] needs a question of 1 to %d characters and an answer of 1 to %d',
                    $path,
                    $index,
                    self::QUESTION_MAX_LENGTH,
                    self::TEXT_MAX_LENGTH
                ));
            }
            $items[] = self::wrap(self::FAQ_BLOCK . '-item', self::paragraph($answer), ['question' => $question]);
        }

        return self::wrap(self::FAQ_BLOCK, implode("\n\n", $items), $title === '' ? [] : ['title' => $title]);
    }

    /**
     * Rank Math's table of contents. The block stores both the list and its
     * markup (its save.js); the editor updates them when a heading changes.
     *
     * @param array<int, array{level: int, content: string, anchor: string}> $headings
     */
    private function tableOfContents(array $headings, string $path): string|WP_Error
    {
        if (!WP_Block_Type_Registry::get_instance()->is_registered(self::TOC_BLOCK)) {
            return self::invalid("{$path}: a table of contents needs the Rank Math plugin, which is off; leave it out");
        }
        if (count($headings) < self::TOC_MIN_HEADINGS) {
            return self::invalid(sprintf('%s: a table of contents needs at least %d headings', $path, self::TOC_MIN_HEADINGS));
        }
        // Rank Math leaves out whatever is above the first heading's level.
        if ($headings[array_key_first($headings)]['level'] !== self::HEADING_TYPES['heading']) {
            return self::invalid("{$path}: with a table of contents the first heading must be a heading, not a subheading");
        }

        $list = '';
        $open = false; // whether a nested list is
        foreach (array_values($headings) as $index => $heading) {
            $nested = $heading['level'] > self::HEADING_TYPES['heading'];
            $list  .= match (true) {
                $index === 0       => '',
                $nested && !$open  => '<ul>',
                !$nested && $open  => '</li></ul></li>',
                default            => '</li>',
            };
            $list .= sprintf(
                '<li class=""><a href="#%s">%s</a>',
                $heading['anchor'],
                self::escapeBrackets(esc_html($heading['content']))
            );
            $open = $nested;
        }
        $list .= $open ? '</li></ul></li>' : '</li>';

        return self::wrap(
            self::TOC_BLOCK,
            '<div class="wp-block-rank-math-toc-block" id="rank-math-toc"><h2>' . self::TOC_TITLE . "</h2><nav><ul>{$list}</ul></nav></div>",
            [
                'title'     => self::TOC_TITLE,
                'headings'  => array_map(static fn(array $heading): array => [
                    'key'             => wp_generate_uuid4(),
                    'content'         => $heading['content'],
                    'level'           => $heading['level'],
                    'link'            => '#' . $heading['anchor'],
                    'disable'         => false,
                    'isUpdated'       => false,
                    'isGeneratedLink' => true,
                ], array_values($headings)),
                'listStyle' => 'ul',
            ]
        );
    }

    /**
     * The headings with a unique id each, by section index.
     *
     * @param list<array<string, mixed>> $sections
     * @return array<int, array{level: int, content: string, anchor: string}>
     */
    private static function headings(array $sections): array
    {
        $headings = [];
        $used     = [];
        foreach ($sections as $index => $section) {
            $level   = self::HEADING_TYPES[$section['type'] ?? ''] ?? null;
            $content = $level === null ? '' : self::plainText($section['text'] ?? '');
            if ($level === null || $content === '') {
                continue; // an empty heading is refused by text()
            }

            // Letters of any alphabet, as in the anchors the editor makes.
            $base   = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower($content)), '-') ?: 'section';
            $anchor = $base;
            for ($i = 2; isset($used[$anchor]); $i++) {
                $anchor = "{$base}-{$i}";
            }
            $used[$anchor] = true;

            $headings[$index] = ['level' => $level, 'content' => $content, 'anchor' => $anchor];
        }

        return $headings;
    }

    private static function paragraph(string $html): string
    {
        return self::wrap('core/paragraph', "<p>{$html}</p>");
    }

    /** Headings are plain text: WordPress shows them in menus and outlines. */
    private static function heading(string $html, int $level, string $anchor): string
    {
        $text = wp_strip_all_tags(str_replace('<br>', ' ', $html));
        $id   = $anchor === '' ? '' : " id=\"{$anchor}\"";

        return self::wrap(
            'core/heading',
            "<h{$level} class=\"wp-block-heading\"{$id}>{$text}</h{$level}>",
            $level === 2 ? [] : ['level' => $level]
        );
    }

    /**
     * @param list<string>         $items
     * @param array<string, mixed> $attributes
     */
    private static function listing(array $items, string $tag, array $attributes = []): string
    {
        $blocks = array_map(static fn(string $item): string => self::wrap('core/list-item', "<li>{$item}</li>"), $items);

        return self::wrap(
            'core/list',
            "<{$tag} class=\"wp-block-list\">" . implode("\n\n", $blocks) . "</{$tag}>",
            $attributes
        );
    }

    /** @param array<string, mixed> $attributes */
    private static function wrap(string $block, string $html, array $attributes = []): string
    {
        return get_comment_delimited_block_content($block, $attributes, "\n{$html}\n");
    }

    /**
     * Text with links, bold, italic and line breaks; every other tag is dropped.
     *
     * Comments go first: wp_kses() keeps them, and `<!-- wp:… -->` in a text
     * would become a block. Removing one can join two halves into another, so
     * whatever is still there at the end is escaped. Shortcodes work the same
     * way, but escaping alone wouldn't do: the editor writes a plain "[" again
     * when the draft is saved.
     */
    private static function inlineHtml(string $text): string
    {
        return $text
            |> (fn(string $t): string => (string) preg_replace('/<!--.*?(?:-->|$)/s', '', $t))
            |> (fn(string $t): string => (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $t))
            |> (fn(string $t): string => wp_kses($t, self::INLINE_TAGS, self::LINK_PROTOCOLS))
            |> self::withoutShortcodes(...)
            |> (fn(string $t): string => str_replace('<!--', '&lt;!--', $t))
            |> self::escapeBrackets(...)
            |> (fn(string $t): string => (string) preg_replace('/\s+/u', ' ', $t))
            |> force_balance_tags(...)
            |> (fn(string $t): string => (string) preg_replace('#\s*<br\s*/?>\s*#', '<br>', $t)) // as the editor writes it
            |> trim(...);
    }

    /** The same text without tags or entities, for a block attribute. */
    private static function plainText(string $text): string
    {
        return $text
            |> self::inlineHtml(...)
            |> (fn(string $t): string => wp_strip_all_tags(str_replace('<br>', ' ', $t)))
            |> (fn(string $t): string => html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8'))
            |> self::withoutShortcodes(...)
            |> trim(...);
    }

    /** Repeated, as removing one can join two halves into another. */
    private static function withoutShortcodes(string $text): string
    {
        $text = (string) preg_replace('/&(?:#0*91|#x0*5b|lsqb|lbrack);/i', '[', $text);
        do {
            $before = $text;
            $text   = strip_shortcodes($text);
        } while ($text !== $before);

        return $text;
    }

    private static function escapeBrackets(string $html): string
    {
        return str_replace('[', '&#91;', $html);
    }

    private static function fits(string $html, int $max): bool
    {
        $length = mb_strlen(trim(wp_strip_all_tags($html)));

        return $length > 0 && $length <= $max;
    }

    private static function invalid(string $reason): WP_Error
    {
        return new WP_Error('invalid_data', "Nothing was saved: {$reason}.");
    }
}
