<?php

/**
 * Creates a news draft from simple parts (paragraphs, headings, lists,
 * quotes) for an AI client - see News\Mcp\NewsDraftAbility.
 *
 * The caller is a language model that read a text from anywhere, so nothing
 * it sends is trusted:
 *   - the post is always a draft; publishing is NewsPublishService's;
 *   - the block markup is built here. Text keeps links, bold, italic and line
 *     breaks only.
 *     An editor may save raw HTML in WordPress, so core would not filter it;
 *   - block comments and shortcodes in the text are removed or escaped;
 *   - the image is fetched and checked by NewsImageService.
 *
 * SEO: Rank Math reads a news post's description from the excerpt, uncut, and
 * its share image from the featured image. Only the focus keyword is its own.
 *
 * Error messages are plain English: the model reads them, not a visitor.
 *
 * File: inc/news/Services/NewsDraftService.php
 */

declare(strict_types=1);

namespace News\Services;

use News\Core\NewsCore;
use Shared\Policy\BackOfficePolicy;
use Shared\Policy\UrlPolicy;
use WP_Error;
use WP_Term;

final readonly class NewsDraftService
{
    public const int TITLE_MAX_LENGTH   = 160;
    public const int EXCERPT_MAX_LENGTH = 180; // search results cut at about 160
    public const int KEYWORD_MAX_LENGTH = 60;
    public const int ALT_MAX_LENGTH     = 200;
    public const int TEXT_MAX_LENGTH    = 3000;
    public const int SECTIONS_MAX_ITEMS = 100;
    public const int LIST_MAX_ITEMS     = 50;

    /** The section types that hold `items`; the others hold `text`. */
    private const array LIST_TYPES = ['list', 'numbered_list'];
    public const array SECTION_TYPES = ['paragraph', 'heading', 'subheading', 'quote', ...self::LIST_TYPES];

    private const array INLINE_TAGS = ['a' => ['href' => true], 'strong' => [], 'em' => [], 'br' => []];
    private const array LINK_PROTOCOLS = ['http', 'https', 'mailto'];

    private const string KEYWORD_META = 'rank_math_focus_keyword';

    public function __construct(private NewsImageService $images = new NewsImageService()) {}

    /** Editors and administrators only. */
    public static function allows(): bool
    {
        return BackOfficePolicy::allows();
    }

    /**
     * The root categories; a news post has exactly one of them
     * (inc/news-taxonomy-metabox.php).
     *
     * @return array<string, WP_Term> By slug.
     */
    public function categories(): array
    {
        $terms = get_terms([
            'taxonomy'   => NewsCore::TAXONOMY,
            'hide_empty' => false,
            'parent'     => 0,
        ]);

        return is_array($terms) ? array_column($terms, null, 'slug') : [];
    }

    /**
     * @param array{
     *     title?: string,
     *     category?: string,
     *     sections?: list<array{type?: string, text?: string, items?: list<string>}>,
     *     excerpt?: string,
     *     focus_keyword?: string,
     *     image?: array{url?: string, alt?: string},
     *     source_url?: string,
     * } $data
     * @return int|WP_Error The draft's id.
     */
    #[\NoDiscard]
    public function create(array $data): int|WP_Error
    {
        if (!self::allows()) {
            return new WP_Error('forbidden', 'Only editors and administrators may add news. Nothing was saved.');
        }

        $title   = sanitize_text_field($data['title'] ?? '');
        $excerpt = sanitize_text_field($data['excerpt'] ?? '');
        if ($title === '' || mb_strlen($title) > self::TITLE_MAX_LENGTH) {
            return self::invalid(sprintf('title must be 1 to %d characters of plain text', self::TITLE_MAX_LENGTH));
        }
        if ($excerpt === '' || mb_strlen($excerpt) > self::EXCERPT_MAX_LENGTH) {
            return self::invalid(sprintf('excerpt must be 1 to %d characters of plain text', self::EXCERPT_MAX_LENGTH));
        }

        // A comma would make it several keywords.
        $keyword = sanitize_text_field($data['focus_keyword'] ?? '');
        if (mb_strlen($keyword) > self::KEYWORD_MAX_LENGTH || str_contains($keyword, ',')) {
            return self::invalid(sprintf('focus_keyword must be one phrase of at most %d characters, without commas', self::KEYWORD_MAX_LENGTH));
        }

        $alt = sanitize_text_field($data['image']['alt'] ?? '');
        if (isset($data['image']) && ($alt === '' || mb_strlen($alt) > self::ALT_MAX_LENGTH)) {
            return self::invalid(sprintf('image.alt must be 1 to %d characters of plain text', self::ALT_MAX_LENGTH));
        }

        $categories = $this->categories();
        $category   = $categories[$data['category'] ?? ''] ?? null;
        if ($category === null) {
            return self::invalid('category must be one of: ' . implode(', ', array_keys($categories)));
        }

        $content = $this->content($data['sections'] ?? [], $data['source_url'] ?? '');
        if (is_wp_error($content)) {
            return $content;
        }

        $existing = $this->idByTitle($title);
        if ($existing) {
            return new WP_Error('duplicate_title', sprintf(
                'A news post with this title already exists (id %d). Nothing was saved. Do not retry with another title unless the user asks for a second post.',
                $existing
            ));
        }

        // Last of the checks, as it is the slow one.
        $image = isset($data['image']) ? $this->images->fetch($data['image']['url'] ?? '') : null;
        if (is_wp_error($image)) {
            return $image;
        }

        $id = wp_insert_post(wp_slash([
            'post_type'    => NewsCore::POST_TYPE,
            'post_status'  => 'draft',
            'post_author'  => get_current_user_id(),
            'post_title'   => $title,
            'post_excerpt' => $excerpt,
            'post_content' => $content,
            'meta_input'   => $keyword === '' ? [] : [self::KEYWORD_META => $keyword],
        ]), true);
        if (is_wp_error($id)) {
            if ($image !== null) {
                wp_delete_file($image);
            }
            return $id;
        }

        // Both are tried, so that one failure doesn't cost the other.
        $failed = array_keys(array_filter([
            'category' => is_wp_error(wp_set_object_terms($id, [$category->term_id], NewsCore::TAXONOMY)),
            'image'    => $image !== null && is_wp_error($this->images->attach($image, $id, $alt)),
        ]));

        return $failed
            ? new WP_Error('partly_saved', sprintf(
                'The draft was saved (id %d), but without its %s. Do not create it again; ask the user to add what is missing in WordPress.',
                $id,
                implode(' and ', $failed)
            ))
            : $id;
    }

    /** The news post with exactly this title, in any status but the trash; 0 for none. */
    private function idByTitle(string $title): int
    {
        $ids = get_posts([
            'post_type'   => NewsCore::POST_TYPE,
            'post_status' => ['publish', 'future', 'draft', 'pending', 'private'],
            'title'       => wp_slash($title),
            'fields'      => 'ids',
            'numberposts' => 1,
        ]);

        return $ids[0] ?? 0;
    }

    /**
     * The post's block markup: the sections, then the source link.
     *
     * @param list<array{type?: string, text?: string, items?: list<string>}> $sections
     */
    private function content(array $sections, string $sourceUrl): string|WP_Error
    {
        $count = count($sections);
        if ($count === 0 || $count > self::SECTIONS_MAX_ITEMS) {
            return self::invalid(sprintf('sections must hold 1 to %d items', self::SECTIONS_MAX_ITEMS));
        }

        $blocks = [];
        foreach ($sections as $index => $section) {
            $block = $this->block($section, "sections[{$index}]");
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
     * One section as a block.
     *
     * @param array{type?: string, text?: string, items?: list<string>} $section
     * @param string $path Where it is in the input, for the error message.
     */
    private function block(array $section, string $path): string|WP_Error
    {
        $type = $section['type'] ?? '';
        if (!in_array($type, self::SECTION_TYPES, true)) {
            return self::invalid("{$path}.type must be one of: " . implode(', ', self::SECTION_TYPES));
        }

        $isList = in_array($type, self::LIST_TYPES, true);
        $texts  = $isList ? $section['items'] ?? [] : [$section['text'] ?? ''];
        if ($isList && (!$texts || count($texts) > self::LIST_MAX_ITEMS)) {
            return self::invalid(sprintf('%s.items must hold 1 to %d items', $path, self::LIST_MAX_ITEMS));
        }

        $clean = array_map(self::inlineHtml(...), $texts);
        foreach ($clean as $html) {
            $length = mb_strlen(trim(wp_strip_all_tags($html)));
            if ($length === 0 || $length > self::TEXT_MAX_LENGTH) {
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
            'heading'       => self::heading($clean[0], 2),
            'subheading'    => self::heading($clean[0], 3),
            'quote'         => self::wrap(
                'quote',
                '<blockquote class="wp-block-quote">' . self::paragraph($clean[0]) . '</blockquote>'
            ),
            'list'          => self::listing($clean, 'ul'),
            'numbered_list' => self::listing($clean, 'ol', ['ordered' => true]),
        };
    }

    private static function paragraph(string $html): string
    {
        return self::wrap('paragraph', "<p>{$html}</p>");
    }

    /** Headings are plain text: WordPress shows them in menus and outlines. */
    private static function heading(string $html, int $level): string
    {
        $text = wp_strip_all_tags(str_replace('<br>', ' ', $html));

        return self::wrap(
            'heading',
            "<h{$level} class=\"wp-block-heading\">{$text}</h{$level}>",
            $level === 2 ? [] : ['level' => $level]
        );
    }

    /**
     * @param list<string>         $items
     * @param array<string, mixed> $attributes
     */
    private static function listing(array $items, string $tag, array $attributes = []): string
    {
        $blocks = array_map(static fn(string $item): string => self::wrap('list-item', "<li>{$item}</li>"), $items);

        return self::wrap(
            'list',
            "<{$tag} class=\"wp-block-list\">" . implode("\n\n", $blocks) . "</{$tag}>",
            $attributes
        );
    }

    /** @param array<string, mixed> $attributes */
    private static function wrap(string $block, string $html, array $attributes = []): string
    {
        return get_comment_delimited_block_content("core/{$block}", $attributes, "\n{$html}\n");
    }

    /**
     * Text with links, bold, italic and line breaks; every other tag is dropped.
     *
     * Comments go first: wp_kses() keeps them, and `<!-- wp:… -->` in a text
     * would become a block. Removing one can join two halves into another, so
     * whatever is still there at the end is escaped. Shortcodes work the same
     * way: escaping alone wouldn't do, as the editor writes a plain "[" again
     * when the draft is saved.
     */
    private static function inlineHtml(string $text): string
    {
        return $text
            |> (fn(string $t): string => (string) preg_replace('/<!--.*?(?:-->|$)/s', '', $t))
            |> (fn(string $t): string => (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $t))
            |> strip_shortcodes(...)
            |> (fn(string $t): string => wp_kses($t, self::INLINE_TAGS, self::LINK_PROTOCOLS))
            |> (fn(string $t): string => str_replace(['<!--', '['], ['&lt;!--', '&#91;'], $t))
            |> (fn(string $t): string => (string) preg_replace('/\s+/u', ' ', $t))
            |> force_balance_tags(...)
            |> (fn(string $t): string => (string) preg_replace('#\s*<br\s*/?>\s*#', '<br>', $t)) // as the editor writes it
            |> trim(...);
    }

    private static function invalid(string $reason): WP_Error
    {
        return new WP_Error('invalid_data', "Nothing was saved: {$reason}.");
    }
}
