<?php

/**
 * Publishes a news draft, now or at a set time, for an AI client - see
 * News\Mcp\NewsPublishAbility.
 *
 * Kept apart from NewsDraftService on purpose: the client that reads an
 * unknown text saves a draft, and going public is a second call that the
 * person at the client can allow or refuse by itself.
 *
 * File: inc/news/Services/NewsPublishService.php
 */

declare(strict_types=1);

namespace News\Services;

use DateTimeImmutable;
use News\Core\NewsCore;
use Shared\Policy\BackOfficePolicy;
use WP_Error;
use WP_Post;

final readonly class NewsPublishService
{
    public const string TIME_FORMAT = 'Y-m-d H:i';

    private const array FROM_STATUSES = ['draft', 'pending', 'future'];

    /** WordPress publishes at once what is due within a minute. */
    private const int MIN_DELAY = 2 * MINUTE_IN_SECONDS;
    /** A date further away is more likely a wrong year. */
    private const int MAX_DELAY = YEAR_IN_SECONDS;

    /** Editors and administrators only. */
    public static function allows(): bool
    {
        return BackOfficePolicy::allows();
    }

    /**
     * @param string $publishAt Site time in TIME_FORMAT; '' for now.
     * @return WP_Post|WP_Error The post as saved.
     */
    #[\NoDiscard]
    public function publish(int $id, string $publishAt = ''): WP_Post|WP_Error
    {
        $post = self::allows() ? get_post($id) : null;
        if (!self::allows() || ($post && !current_user_can('edit_post', $id)) || !current_user_can('publish_posts')) {
            return new WP_Error('forbidden', 'Only editors and administrators may publish news. Nothing was changed.');
        }
        if (!$post || $post->post_type !== NewsCore::POST_TYPE) {
            return new WP_Error('not_found', "There is no news post with id {$id}. Nothing was changed.");
        }
        if (!in_array($post->post_status, self::FROM_STATUSES, true)) {
            return new WP_Error('wrong_status', sprintf(
                'Nothing was changed: the news post %d is "%s"; only a draft or a scheduled post can be published.',
                $id,
                $post->post_status
            ));
        }
        if (trim($post->post_title) === '' || !has_term('', NewsCore::TAXONOMY, $post)) {
            return new WP_Error('incomplete', 'Nothing was changed: the post needs a title and a category first. Ask the user to add them in WordPress.');
        }

        $date = $publishAt === '' ? current_datetime() : self::parse($publishAt);
        if (is_wp_error($date)) {
            return $date;
        }

        $local = $date->format('Y-m-d H:i:s');
        // The date is always set: a scheduled post keeps its future date
        // otherwise, and WordPress would schedule it again.
        $saved = wp_update_post([
            'ID'            => $id,
            'post_status'   => $publishAt === '' ? 'publish' : 'future',
            'post_date'     => $local,
            'post_date_gmt' => get_gmt_from_date($local),
            'edit_date'     => true,
        ], true);

        return is_wp_error($saved) ? $saved : get_post($id);
    }

    private static function parse(string $publishAt): DateTimeImmutable|WP_Error
    {
        $now  = current_datetime();
        $date = DateTimeImmutable::createFromFormat('!' . self::TIME_FORMAT, $publishAt, wp_timezone());

        // Written back it must be the same: PHP turns 31 February into March,
        // and moves an hour that the change to summer time skips.
        $problem = match (true) {
            !$date || $date->format(self::TIME_FORMAT) !== $publishAt
                => 'publish_at must be a real date and time, written like 2027-01-31 09:30',
            $date->getTimestamp() < $now->getTimestamp() + self::MIN_DELAY
                => 'publish_at must be at least two minutes from now; leave it out to publish at once',
            $date->getTimestamp() > $now->getTimestamp() + self::MAX_DELAY
                => 'publish_at is more than a year away',
            default => null,
        };

        return $problem === null ? $date : new WP_Error('invalid_time', sprintf(
            'Nothing was changed: %s. It is now %s at the site (%s).',
            $problem,
            $now->format(self::TIME_FORMAT),
            wp_timezone_string()
        ));
    }
}
