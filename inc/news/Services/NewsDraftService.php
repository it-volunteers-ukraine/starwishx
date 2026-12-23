<?php

/**
 * Creates a news draft for an AI client - see News\Mcp\NewsDraftAbility.
 *
 * The caller is a language model that read a text from anywhere, so nothing
 * it sends is trusted:
 *   - the post is always a draft; publishing is NewsPublishService's;
 *   - NewsContentBuilder makes the block markup from the sections;
 *   - NewsImageService fetches and checks the images.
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
use WP_Error;
use WP_Term;

final readonly class NewsDraftService
{
    public const int TITLE_MAX_LENGTH   = 160;
    public const int EXCERPT_MAX_LENGTH = 180; // search results cut at about 160
    public const int KEYWORD_MAX_LENGTH = 60;

    /** The featured image's key among the section indexes. */
    private const int FEATURED = -1;
    private const string KEYWORD_META = 'rank_math_focus_keyword';

    public function __construct(
        private NewsImageService $images = new NewsImageService(),
        private NewsContentBuilder $builder = new NewsContentBuilder(),
    ) {}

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
     *     sections?: list<array<string, mixed>>,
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

        $categories = $this->categories();
        $category   = $categories[$data['category'] ?? ''] ?? null;
        if ($category === null) {
            return self::invalid('category must be one of: ' . implode(', ', array_keys($categories)));
        }

        $sections = $data['sections'] ?? [];
        $source   = $data['source_url'] ?? '';
        $content  = $this->builder->build($sections, $source);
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

        // After every other check, as they are slow to fetch.
        $images = $this->importImages($data['image'] ?? null, $sections, $title);
        if (is_wp_error($images)) {
            return $images;
        }

        // Again, now that the images have an id and an address.
        $content = $this->builder->build($sections, $source, $images);
        $id      = is_wp_error($content) ? $content : wp_insert_post(wp_slash([
            'post_type'    => NewsCore::POST_TYPE,
            'post_status'  => 'draft',
            'post_author'  => get_current_user_id(),
            'post_title'   => $title,
            'post_excerpt' => $excerpt,
            'post_content' => $content,
            'meta_input'   => array_filter([
                self::KEYWORD_META => $keyword,
                '_thumbnail_id'    => $images[self::FEATURED] ?? 0,
            ]),
        ]), true);
        if (is_wp_error($id)) {
            self::deleteImages($images);
            return $id;
        }

        foreach ($images as $imageId) {
            wp_update_post(['ID' => $imageId, 'post_parent' => $id]);
        }

        return is_wp_error(wp_set_object_terms($id, [$category->term_id], NewsCore::TAXONOMY))
            ? new WP_Error('category_failed', sprintf(
                'The draft was saved (id %d), but without its category. Do not create it again; ask the user to set the category in WordPress.',
                $id
            ))
            : $id;
    }

    /**
     * The featured image and those in the text; all of them or none.
     *
     * @param array<string, mixed>|null  $featured
     * @param list<array<string, mixed>> $sections
     * @return array<int, int>|WP_Error Attachment ids by section index, the featured one at FEATURED.
     */
    private function importImages(?array $featured, array $sections, string $title): array|WP_Error
    {
        $wanted = $featured === null ? [] : [self::FEATURED => $featured];
        foreach ($sections as $index => $section) {
            if ($section['type'] === 'image') {
                $wanted[$index] = $section['image'];
            }
        }

        $ids = [];
        foreach ($wanted as $index => $image) {
            $path = $index === self::FEATURED ? 'image' : "sections[{$index}].image";
            $alt  = NewsContentBuilder::alt($image, $path);
            $id   = is_wp_error($alt) ? $alt : $this->images->import($image['url'] ?? '', $alt, $title, $path);
            if (is_wp_error($id)) {
                self::deleteImages($ids);
                return $id;
            }
            $ids[$index] = $id;
        }

        return $ids;
    }

    /** @param array<int, int> $ids Attachments made in this call. */
    private static function deleteImages(array $ids): void
    {
        foreach ($ids as $id) {
            wp_delete_attachment($id, true);
        }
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

    private static function invalid(string $reason): WP_Error
    {
        return new WP_Error('invalid_data', "Nothing was saved: {$reason}.");
    }
}
