<?php

/**
 * News drafts from an AI client: who may add one, that it is always a draft,
 * and that nothing in the text it sends becomes code, a block or a shortcode.
 * The ability is run the way the MCP Adapter runs it (WP_Ability::execute()).
 *
 * File: tests/php/News/NewsDraftTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\News;

use News\Mcp\NewsDraftAbility;
use News\Mcp\NewsPublishAbility;
use News\Services\NewsContentBuilder;
use News\Services\NewsDraftService;
use WP_Ability;
use WP_Error;
use WP_Post;
use WP_UnitTestCase;

final class NewsDraftTest extends WP_UnitTestCase
{
    private const string TAXONOMY = 'category-oportunities';

    #[\Override]
    public function set_up(): void
    {
        parent::set_up();

        // SCF's acf-json registers these on a real site.
        register_post_type('news', [
            'public'       => true,
            'show_in_rest' => true,
            'supports'     => ['title', 'editor', 'excerpt', 'author'],
        ]);
        register_taxonomy(self::TAXONOMY, 'news', ['hierarchical' => true]);

        $parent = self::factory()->term->create(['taxonomy' => self::TAXONOMY, 'name' => 'Support', 'slug' => 'support']);
        self::factory()->term->create(['taxonomy' => self::TAXONOMY, 'slug' => 'child', 'parent' => $parent]);

        $this->logIn('editor');
    }

    private function logIn(string $role): int
    {
        $userId = self::factory()->user->create(['role' => $role]);
        wp_set_current_user($userId);
        return $userId;
    }

    /**
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private static function input(array $changes = []): array
    {
        return [
            'title'    => 'Open call for volunteers',
            'category' => 'support',
            'excerpt'  => 'Applications are open to all.',
            'sections' => [['type' => 'paragraph', 'text' => 'Applications are open.']],
            ...$changes,
        ];
    }

    /** @param array<string, mixed> $changes */
    private function create(array $changes = []): WP_Post
    {
        $id = (new NewsDraftService())->create(self::input($changes));
        $this->assertIsInt($id, is_wp_error($id) ? $id->get_error_message() : '');
        return get_post($id);
    }

    /** @param array<string, mixed> $changes */
    private function assertRefused(string $code, array $changes = []): void
    {
        $result = (new NewsDraftService())->create(self::input($changes));

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame($code, $result->get_error_code());
    }

    private function newsCount(): int
    {
        return count(get_posts(['post_type' => 'news', 'post_status' => 'any', 'numberposts' => -1]));
    }

    /** @dataProvider staffProvider */
    public function test_staff_get_a_draft_of_their_own(string $role): void
    {
        $userId = $this->logIn($role);
        $post   = $this->create(['excerpt' => 'Short.']);

        $this->assertSame('news', $post->post_type);
        $this->assertSame('draft', $post->post_status);
        $this->assertSame($userId, (int) $post->post_author);
        $this->assertSame('Short.', $post->post_excerpt);
        $this->assertSame(['support'], wp_get_post_terms($post->ID, self::TAXONOMY, ['fields' => 'slugs']));
    }

    /** @return array<string, array{string}> */
    public function staffProvider(): array
    {
        return ['editor' => ['editor'], 'administrator' => ['administrator']];
    }

    /** @dataProvider othersProvider */
    public function test_others_are_refused(string $role): void
    {
        $role === '' ? wp_set_current_user(0) : $this->logIn($role);

        $this->assertRefused('forbidden');
        $this->assertSame(0, $this->newsCount());
    }

    /** @return array<string, array{string}> */
    public function othersProvider(): array
    {
        return [
            'guest'       => [''],
            'subscriber'  => ['subscriber'],
            'contributor' => ['contributor'],
            'author'      => ['author'],
        ];
    }

    public function test_a_status_in_the_data_changes_nothing(): void
    {
        $this->assertSame('draft', $this->create(['status' => 'publish', 'post_status' => 'publish'])->post_status);
    }

    /** @dataProvider categoryProvider */
    public function test_only_a_root_category_is_accepted(string $slug): void
    {
        $this->assertRefused('invalid_data', ['category' => $slug]);
        $this->assertSame(0, $this->newsCount());
    }

    /** @return array<string, array{string}> */
    public function categoryProvider(): array
    {
        return ['none' => [''], 'unknown' => ['made-up'], 'child' => ['child']];
    }

    public function test_a_second_post_with_the_title_is_refused(): void
    {
        $title = 'Grants: "A\\B" & Co';
        $this->assertSame($title, $this->create(['title' => $title])->post_title);

        $this->assertRefused('duplicate_title', ['title' => $title]);
        $this->assertSame(1, $this->newsCount());
    }

    public function test_sections_become_the_blocks_the_editor_writes(): void
    {
        $content = $this->create(['sections' => [
            ['type' => 'heading', 'text' => 'Who <strong>can</strong> apply'],
            ['type' => 'subheading', 'text' => 'Terms'],
            ['type' => 'paragraph', 'text' => "See <a href=\"https://example.com/a?b=1&c=2\">the\n site</a>"],
            ['type' => 'list', 'items' => ['One', '<em>Two</em>']],
            ['type' => 'numbered_list', 'items' => ['First']],
            ['type' => 'quote', 'text' => 'Together'],
        ]])->post_content;

        $blocks = array_values(array_filter(parse_blocks($content), static fn(array $b): bool => $b['blockName'] !== null));

        $this->assertSame(
            ['core/heading', 'core/heading', 'core/paragraph', 'core/list', 'core/list', 'core/quote'],
            array_column($blocks, 'blockName')
        );
        $this->assertSame(['level' => 3], $blocks[1]['attrs']);
        $this->assertSame(['ordered' => true], $blocks[4]['attrs']);
        $this->assertCount(2, $blocks[3]['innerBlocks']);
        $this->assertSame('core/paragraph', $blocks[5]['innerBlocks'][0]['blockName']);
        $this->assertStringContainsString('<h2 class="wp-block-heading">Who can apply</h2>', $content);
        $this->assertStringContainsString('<a href="https://example.com/a?b=1&amp;c=2">the site</a>', $content);
        $this->assertStringContainsString('<li><em>Two</em></li>', $content);
    }

    /** @dataProvider hostileProvider */
    public function test_hostile_text_stays_text(string $text): void
    {
        add_shortcode('sw_test', static fn(): string => 'SHORTCODE-RAN');

        foreach (['paragraph', 'heading', 'quote'] as $i => $type) {
            $post = $this->create([
                'title'    => "Hostile {$i}",
                'sections' => [['type' => $type, 'text' => "Hello {$text} bye"]],
            ]);
            $html = apply_filters('the_content', $post->post_content);

            $names = array_filter(array_column(parse_blocks($post->post_content), 'blockName'));
            $this->assertSame(["core/{$type}"], array_values($names));
            $this->assertStringContainsString('Hello', $html);
            $this->assertStringNotContainsString('SHORTCODE-RAN', $html);
            $this->assertDoesNotMatchRegularExpression('/<(script|iframe|img|style|form)|<[^>]+\son\w+=|href="javascript/i', $html);
        }

        remove_shortcode('sw_test');
    }

    /** @return array<string, array{string}> */
    public function hostileProvider(): array
    {
        return [
            'script'           => ['<script>alert(1)</script>'],
            'split script'     => ['<scr<!-- x -->ipt>alert(1)</script>'],
            'handler'          => ['<a href="https://e.com" onclick="alert(1)">x</a><img src=x onerror=alert(1)>'],
            'javascript link'  => ['<a href="javascript:alert(1)">x</a>'],
            'block'            => ['<!-- wp:html --><iframe src="https://e.com"></iframe><!-- /wp:html -->'],
            'split block'      => ['<!-<!-- x -->- wp:latest-posts /-->'],
            'tag-split block'  => ['<!<b>-- wp:latest-posts /-->'],
            'unclosed comment' => ['ok <!-- wp:latest-posts /--'],
            'closing block'    => ['</p><!-- /wp:paragraph --><!-- wp:latest-posts /-->'],
            'shortcode'        => ['[sw_test]'],
            'split shortcode'  => ['[sw_[sw_test]test]'],
            'unclosed link'    => ['<a href="https://e.com">x'],
        ];
    }

    /** The editor writes `&#91;` back as "[" when the draft is saved. */
    public function test_a_shortcode_is_gone_not_just_escaped(): void
    {
        add_shortcode('sw_test', static fn(): string => 'SHORTCODE-RAN');
        $content = $this->create(['sections' => [['type' => 'paragraph', 'text' => 'Grant [up to 500] [sw_test]']]])->post_content;
        remove_shortcode('sw_test');

        $this->assertStringNotContainsString('sw_test', $content);
        $this->assertStringContainsString('Grant [up to 500]', html_entity_decode($content));
    }

    public function test_line_breaks_are_kept(): void
    {
        $content = $this->create(['sections' => [
            ['type' => 'paragraph', 'text' => "<strong>One.<br>Two. <br />\nThree.</strong>"],
            ['type' => 'heading', 'text' => 'Four<br>five'],
        ]])->post_content;

        $this->assertStringContainsString('<p><strong>One.<br>Two.<br>Three.</strong></p>', $content);
        $this->assertStringContainsString('>Four five</h2>', $content);
    }

    /** Rank Math reads this meta; the description it takes from the excerpt. */
    public function test_the_focus_keyword_is_saved_for_rank_math(): void
    {
        $post = $this->create(['focus_keyword' => ' volunteers\\ "abroad" ']);
        $this->assertSame('volunteers\\ "abroad"', get_post_meta($post->ID, 'rank_math_focus_keyword', true));

        $post = $this->create(['title' => 'Without one']);
        $this->assertFalse(metadata_exists('post', $post->ID, 'rank_math_focus_keyword'));
    }

    public function test_the_source_link_is_the_last_line(): void
    {
        $content = $this->create(['source_url' => 'https://example.com/post?id=1'])->post_content;

        $this->assertMatchesRegularExpression(
            '#<p>[^<]+: <a href="https://example\.com/post\?id=1">example\.com</a></p>\s*<!-- /wp:paragraph -->$#',
            $content
        );
        $this->assertRefused('invalid_data', ['title' => 'Another', 'source_url' => 'javascript:alert(1)']);
    }

    /**
     * @dataProvider invalidProvider
     * @param array<string, mixed> $changes
     */
    public function test_data_over_the_limits_is_refused(array $changes): void
    {
        $this->assertRefused('invalid_data', $changes);
        $this->assertSame(0, $this->newsCount());
    }

    /** @return array<string, array{array<string, mixed>}> */
    public function invalidProvider(): array
    {
        return [
            'no title'       => [['title' => ' <b></b> ']],
            'long title'     => [['title' => str_repeat('я', NewsDraftService::TITLE_MAX_LENGTH + 1)]],
            'no excerpt'     => [['excerpt' => ' ']],
            'long keyword'   => [['focus_keyword' => str_repeat('я', NewsDraftService::KEYWORD_MAX_LENGTH + 1)]],
            'two keywords'   => [['focus_keyword' => 'grants, volunteers']],
            'long excerpt'   => [['excerpt' => str_repeat('я', NewsDraftService::EXCERPT_MAX_LENGTH + 1)]],
            'no sections'    => [['sections' => []]],
            'unknown type'   => [['sections' => [['type' => 'html', 'text' => 'x']]]],
            'empty text'     => [['sections' => [['type' => 'paragraph', 'text' => '<img src="x">']]]],
            'long text'      => [['sections' => [['type' => 'paragraph', 'text' => str_repeat('я', NewsContentBuilder::TEXT_MAX_LENGTH + 1)]]]],
            'list, no items' => [['sections' => [['type' => 'list', 'text' => 'x']]]],
        ];
    }

    public function test_the_ability_answers_with_what_was_saved(): void
    {
        $result = $this->ability()->execute(self::input());

        $this->assertIsArray($result, is_wp_error($result) ? $result->get_error_message() : '');
        $this->assertSame('draft', $result['status']);
        $this->assertSame('Support', $result['category']);
        $this->assertStringContainsString("post={$result['id']}&action=edit", $result['edit_url']);
    }

    public function test_the_ability_offers_root_categories_and_no_other_fields(): void
    {
        $schema = $this->ability()->get_input_schema();
        $this->assertSame(['support'], $schema['properties']['category']['enum']);

        // Unknown fields are an error, not ignored: the client learns that this tool can't publish.
        $result = $this->ability()->execute(self::input(['status' => 'publish']));
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame(0, $this->newsCount());
    }

    public function test_the_ability_refuses_a_contributor(): void
    {
        $this->logIn('contributor');

        $this->assertNotTrue($this->ability()->check_permissions(self::input()));
        $this->assertInstanceOf(WP_Error::class, $this->ability()->execute(self::input()));
        $this->assertSame(0, $this->newsCount());
    }

    /** The tests run without WP-CLI, like a web request: no ability, no web server. */
    public function test_nothing_is_exposed_to_web_requests(): void
    {
        $this->assertFalse(wp_has_ability(NewsDraftAbility::NAME));
        $this->assertFalse(wp_has_ability(NewsPublishAbility::NAME));
        $this->assertFalse(has_action('mcp_adapter_init'));
        $this->assertFalse(apply_filters('mcp_adapter_create_default_server', true));
    }

    private function ability(): WP_Ability
    {
        return new WP_Ability(NewsDraftAbility::NAME, (new NewsDraftAbility())->definition());
    }
}
