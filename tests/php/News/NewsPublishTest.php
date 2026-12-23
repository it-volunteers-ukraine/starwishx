<?php

/**
 * Publishing a news draft for an AI client: who may, from which status, and
 * that a time is site time and is taken literally.
 *
 * File: tests/php/News/NewsPublishTest.php
 */

declare(strict_types=1);

namespace Starwishx\Tests\News;

use News\Mcp\NewsPublishAbility;
use News\Services\NewsPublishService;
use WP_Ability;
use WP_Error;
use WP_UnitTestCase;

final class NewsPublishTest extends WP_UnitTestCase
{
    #[\Override]
    public function set_up(): void
    {
        parent::set_up();
        register_post_type('news', ['public' => true, 'supports' => ['title', 'editor', 'excerpt', 'thumbnail']]);
        register_taxonomy('category-oportunities', 'news', ['hierarchical' => true]);
        self::factory()->term->create(['taxonomy' => 'category-oportunities', 'slug' => 'support']);
        update_option('timezone_string', 'Europe/Kiev');
        $this->logIn('editor');
    }

    private function logIn(string $role): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => $role]));
    }

    /** @param array<string, mixed> $changes */
    private function news(array $changes = []): int
    {
        $id = self::factory()->post->create([
            'post_type'    => 'news',
            'post_status'  => 'draft',
            'post_title'   => 'Open call',
            'post_content' => wp_slash('<p>A \\ "b"</p>'),
            ...$changes,
        ]);
        wp_set_object_terms($id, 'support', 'category-oportunities');
        return $id;
    }

    private static function siteTime(string $change): string
    {
        return current_datetime()->modify($change)->format(NewsPublishService::TIME_FORMAT);
    }

    /** @return array<string, mixed>|WP_Error */
    private function runAbility(int $id, ?string $at = null): array|WP_Error
    {
        $ability = new WP_Ability(NewsPublishAbility::NAME, (new NewsPublishAbility())->definition());
        return $ability->execute(['id' => $id, ...($at === null ? [] : ['publish_at' => $at])]);
    }

    private function assertRefused(string $code, int $id, string $at = ''): void
    {
        $before = get_post($id);
        $result = (new NewsPublishService())->publish($id, $at);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame($code, $result->get_error_code());
        $this->assertEquals($before, get_post($id));
    }

    public function test_a_draft_is_published_now(): void
    {
        $id     = $this->news(['post_date' => '2020-01-01 10:00:00', 'post_excerpt' => '']);
        $result = $this->runAbility($id);

        $this->assertIsArray($result, is_wp_error($result) ? $result->get_error_message() : '');
        $this->assertSame('publish', $result['status']);
        $this->assertSame(get_permalink($id), $result['url']);
        $this->assertSame(['image', 'excerpt'], $result['missing']);
        $post = get_post($id);
        $this->assertEqualsWithDelta(time(), strtotime($post->post_date_gmt . ' UTC'), 5);
        $this->assertSame('open-call', $post->post_name);
        $this->assertSame('<p>A \\ "b"</p>', $post->post_content);
    }

    public function test_a_time_schedules_it_in_site_time(): void
    {
        $id     = $this->news(['post_excerpt' => 'Short.']);
        $at     = self::siteTime('+3 days');
        $result = $this->runAbility($id, $at);

        $this->assertIsArray($result, is_wp_error($result) ? $result->get_error_message() : '');
        $this->assertSame(['future', $at, null, ['image']], [$result['status'], $result['date'], $result['url'], $result['missing']]);
        $due = (new \DateTimeImmutable($at, new \DateTimeZone('Europe/Kiev')))->getTimestamp();
        $this->assertSame($due, wp_next_scheduled('publish_future_post', [$id]));
    }

    public function test_a_scheduled_post_can_be_moved_or_published(): void
    {
        $id      = $this->news();
        $service = new NewsPublishService();
        $this->assertNotWPError($service->publish($id, self::siteTime('+3 days')));

        $at = self::siteTime('+5 days');
        $this->assertSame("{$at}:00", $service->publish($id, $at)->post_date);
        $this->assertSame(strtotime(get_post($id)->post_date_gmt . ' UTC'), wp_next_scheduled('publish_future_post', [$id]));

        $this->assertSame('publish', $service->publish($id)->post_status);
        $this->assertFalse(wp_next_scheduled('publish_future_post', [$id]));
    }

    /** @dataProvider timeProvider */
    public function test_a_wrong_time_changes_nothing(string $at): void
    {
        $this->assertRefused('invalid_time', $this->news(), str_starts_with($at, '~') ? self::siteTime(substr($at, 1)) : $at);
    }

    /** @return array<string, array{string}> */
    public function timeProvider(): array
    {
        $next = (int) gmdate('Y') + 1;
        return [
            'past'             => ['~-1 hour'],
            'this minute'      => ['~+0 minutes'],
            'over a year'      => ['~+13 months'],
            'words'            => ['tomorrow'],
            'no such day'      => ["{$next}-02-31 10:00"],
            'no such hour'     => ["{$next}-01-10 25:00"],
            'with a zone'      => ["{$next}-01-10T10:00:00Z"],
        ];
    }

    /** Clocks in Kyiv go from 03:00 to 04:00 on the last Sunday of March. */
    public function test_an_hour_that_does_not_exist_is_refused(): void
    {
        $year = (int) current_datetime()->format('Y');
        $day  = new \DateTimeImmutable("last sunday of march {$year}");
        if ($day <= new \DateTimeImmutable('+1 day')) {
            $day = new \DateTimeImmutable('last sunday of march ' . ($year + 1));
        }
        $this->assertSame('Sunday', $day->format('l'));
        $this->assertRefused('invalid_time', $this->news(), $day->format('Y-m-d') . ' 03:30');
    }

    /** @dataProvider othersProvider */
    public function test_others_are_refused(string $role): void
    {
        $id = $this->news();
        $role === '' ? wp_set_current_user(0) : $this->logIn($role);

        $this->assertRefused('forbidden', $id);
        $this->assertInstanceOf(WP_Error::class, $this->runAbility($id));
        $this->assertSame('draft', get_post_status($id));
    }

    /** @return array<string, array{string}> */
    public function othersProvider(): array
    {
        return ['guest' => [''], 'contributor' => ['contributor'], 'author' => ['author']];
    }

    public function test_only_an_unpublished_news_post_is_taken(): void
    {
        $this->assertRefused('not_found', self::factory()->post->create(['post_status' => 'draft']));
        $this->assertRefused('wrong_status', $this->news(['post_status' => 'publish']));
        $this->assertRefused('wrong_status', $this->news(['post_status' => 'private']));

        $trashed = $this->news();
        wp_trash_post($trashed);
        $this->assertRefused('wrong_status', $trashed);

        $missing = (new NewsPublishService())->publish(999_999);
        $this->assertSame('not_found', $missing instanceof WP_Error ? $missing->get_error_code() : '');
    }

    public function test_a_post_without_a_category_is_refused(): void
    {
        $id = $this->news();
        wp_set_object_terms($id, [], 'category-oportunities');
        $this->assertRefused('incomplete', $id);
    }
}
