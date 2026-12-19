<?php
// File: inc/launchpad/Services/OpportunitiesService.php
declare(strict_types=1);

namespace Launchpad\Services;

use Launchpad\Data\Repositories\CountriesRepository;
use Launchpad\Data\Repositories\OpportunityCountriesRepository;
use Launchpad\Data\Repositories\OpportunityDetailsRepository;
use Launchpad\Enums\OpportunityStatus;
use Shared\Policy\UrlPolicy;
use WP_Error;
use WP_Post;
use WP_Query;
use WP_Term;

final readonly class OpportunitiesService
{
    public const int ITEMS_PER_PAGE = 4;

    public const int TITLE_MIN_LENGTH = 30;
    public const int TITLE_MAX_LENGTH = 108;

    public const int COMPANY_MIN_LENGTH      = 2;
    public const int DESCRIPTION_MIN_LENGTH  = 50;
    public const int DESCRIPTION_MAX_LENGTH  = 4000;
    public const int REQUIREMENTS_MAX_LENGTH = 3000;
    public const int DETAILS_MAX_LENGTH      = 2000;

    // Multi-select limits: the REST validators (OpportunitiesController) and
    // the form's counters / disabled options (OpportunitiesPanel) both read these.
    public const int CATEGORY_MAX_ITEMS      = 10;
    public const int BENEFICIARIES_MAX_ITEMS = 10;

    private const string POST_TYPE     = 'opportunity';
    private const string CATEGORIES    = 'category-oportunities';
    private const string BENEFICIARIES = 'category-beneficiaries';

    /** The repositories are parameters so tests can swap them. */
    public function __construct(
        private OpportunityDetailsRepository $detailsRepository = new OpportunityDetailsRepository(),
        private OpportunityCountriesRepository $countriesRepository = new OpportunityCountriesRepository(),
        private CountriesRepository $countriesDictionary = new CountriesRepository(),
    ) {}

    /**
     * Cleanup hook: remove the details row when an opportunity is deleted.
     *
     * Wired from LaunchpadCore::bootstrap on the delete_post action. No FK
     * cascade (dbDelta limitation), so this is the only thing keeping
     * wp_opportunity_details in sync with wp_posts.
     */
    public function cleanupDetails(int $postId): void
    {
        if (get_post_type($postId) !== self::POST_TYPE) {
            return;
        }

        $this->detailsRepository->deleteByPost($postId);
    }

    /**
     * Cleanup hook: remove junction rows when an opportunity is deleted.
     *
     * Wired from LaunchpadCore::bootstrap on the delete_post action.
     * Mirrors cleanupDetails — same FK-less cascade rationale, same
     * post-type guard so non-opportunity deletions don't pay the DB
     * cost of an empty DELETE.
     */
    public function cleanupCountries(int $postId): void
    {
        if (get_post_type($postId) !== self::POST_TYPE) {
            return;
        }

        $this->countriesRepository->deleteByPost($postId);
    }

    /**
     * Classify a WordPress post-status transition into our domain events.
     *
     * Registered on `transition_post_status` from LaunchpadCore::bootstrap.
     * Filters to the opportunity post type and fires narrow domain events
     * that the Notifications module subscribes to.
     *
     * Trash transitions are intentionally silent — trashing is the moderation
     * lever, and notifying a contributor that their content was trashed tips
     * off bad actors and incentivises account-cycling.
     *
     * Draft → pending is handled by the explicit do_action in saveOpportunity
     * and updateStatus, where we have clean actor context; we don't double-fire here.
     */
    public function handleStatusTransition(string $new, string $old, WP_Post $post): void
    {
        if ($post->post_type !== self::POST_TYPE || $new === $old) {
            return;
        }

        $actorId  = get_current_user_id();
        $authorId = (int) $post->post_author;

        // Author content now public — applies to admin-fast-tracked drafts too.
        if ($new === 'publish' && in_array($old, ['pending', 'draft'], true)) {
            do_action('sw_opportunity_published', $post->ID, [
                'actor_id'  => $actorId,
                'author_id' => $authorId,
            ]);
            return;
        }

        // Editor wants revisions — covers both pending→draft and publish→draft.
        if ($new === 'draft' && in_array($old, ['pending', 'publish'], true)) {
            do_action('sw_opportunity_returned_to_draft', $post->ID, [
                'actor_id'  => $actorId,
                'author_id' => $authorId,
            ]);
        }
    }

    /**
     * Translatable status labels for opportunity cards.
     */
    public static function getStatusLabel(string $slug): string
    {
        return OpportunityStatus::tryFrom($slug)?->label() ?? ucfirst($slug);
    }

    /**
     * One page of the user's opportunities, newest first, and how many
     * there are in all.
     *
     * @param array{statuses?: array<string>, categories?: array<int>} $filters
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function getUserOpportunities(int $userId, array $filters = [], int $limit = self::ITEMS_PER_PAGE, int $offset = 0): array
    {
        $args = [
            'post_type'      => self::POST_TYPE,
            'author'         => $userId,
            'posts_per_page' => $limit,
            'offset'         => $offset,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'post_status'    => ['publish', 'draft', 'pending'],
        ];

        // 1. Filter by Statuses (Dynamic)
        if (!empty($filters['statuses'])) {
            // Only allow valid statuses to be queried
            $args['post_status'] = OpportunityStatus::values(OpportunityStatus::fromList($filters['statuses']));
        }
        // 2. Filter by Categories (Existing)
        if (!empty($filters['categories'])) {
            $args['tax_query'] = [[
                'taxonomy' => self::CATEGORIES,
                'field'    => 'term_id',
                'terms'    => $filters['categories'],
            ]];
        }

        $query = new WP_Query($args);
        /** @var list<WP_Post> $posts */
        $posts = $query->posts;

        // WordPress leaves found_posts at 0 for a page past the end.
        if (!$posts && $offset > 0) {
            return ['items' => [], 'total' => $this->getUserOpportunities($userId, $filters, 1)['total']];
        }

        // Everything a card needs that WP_Query doesn't load, once per page
        // rather than once per card.
        update_post_thumbnail_cache($query);
        $categories    = $this->rootCategoryNames($posts);
        $detailsByPost = $this->detailsRepository->getBatchDates(array_column($posts, 'ID'));

        return [
            'items' => array_map(fn(WP_Post $post): array => $this->card(
                $post,
                $detailsByPost[$post->ID] ?? $this->legacyDates($post->ID),
                $categories[$post->ID]
            ), $posts),
            'total' => $query->found_posts,
        ];
    }

    /**
     * A list card (OpportunityListItem in inc/launchpad/Assets/types.ts).
     *
     * @param array{date_start: ?string, date_end: ?string, is_expired: int|bool} $details
     * @return array<string, mixed>
     */
    private function card(WP_Post $post, array $details, string $category): array
    {
        $permalink   = get_permalink($post);
        $ratingAvg   = (float) get_post_meta($post->ID, '_opportunity_rating_avg', true);
        $ratingCount = (int) get_post_meta($post->ID, '_opportunity_rating_count', true);

        return [
            'id'            => $post->ID,
            'title'         => $post->post_title,
            // The description is the post's own content
            'excerpt'       => wp_trim_words($post->post_excerpt ?: $post->post_content, 30, '...'),
            'thumbnailUrl'  => get_the_post_thumbnail_url($post, 'medium') ?: null,
            'date'          => get_the_date('d.m.y', $post),
            'status'        => $post->post_status,
            'statusLabel'   => self::getStatusLabel($post->post_status),
            'dateStarts'    => sw_parse_date($details['date_start'])?->format('d.m.y') ?? '',
            'dateEnds'      => sw_parse_date($details['date_end'])?->format('d.m.y') ?? '',
            'isExpired'     => (bool) $details['is_expired'],
            'commentsCount' => (int) get_comments_number($post),
            'ratingAvg'     => $ratingCount > 0 ? $ratingAvg : 0,
            'ratingRounded' => $ratingCount > 0 ? (int) round($ratingAvg) : 0,
            'ratingCount'   => $ratingCount,
            'commentsUrl'   => $permalink . '#comments',
            'categoryName'  => $category,
            'editUrl'       => get_edit_post_link($post),
            'viewUrl'       => $permalink,
        ];
    }

    /**
     * The name of each post's root category, by post id ('' for none).
     *
     * A post with only subcategories shows the parent of the first one. The
     * parents aren't among the posts' own terms, so they are loaded together.
     *
     * @param list<WP_Post> $posts
     * @return array<int, string>
     */
    private function rootCategoryNames(array $posts): array
    {
        $roots = [];
        foreach ($posts as $post) {
            $terms = get_the_terms($post, self::CATEGORIES);
            $terms = is_array($terms) ? $terms : [];
            $root  = array_find($terms, static fn(WP_Term $term): bool => $term->parent === 0);

            $roots[$post->ID] = $root->term_id ?? array_first($terms)->parent ?? 0;
        }
        _prime_term_caches($roots, false);

        return array_map(static function (int $termId): string {
            $term = $termId ? get_term($termId, self::CATEGORIES) : null;
            return $term instanceof WP_Term ? $term->name : '';
        }, $roots);
    }

    /**
     * The dates of a post that has no details row (one saved before that
     * table existed, or restored from an old backup), from its meta. There
     * they may be in any of sw_parse_date()'s formats.
     *
     * @return array{date_start: ?string, date_end: ?string, is_expired: bool}
     */
    private function legacyDates(int $postId): array
    {
        $date = static fn(string $key): ?string
            => sw_parse_date((string) get_post_meta($postId, $key, true))?->format('Y-m-d');

        $end = $date('opportunity_date_ends');

        return [
            'date_start' => $date('opportunity_date_starts'),
            'date_end'   => $end,
            'is_expired' => $end !== null && $end < current_time('Y-m-d'),
        ];
    }

    /**
     * Fetch taxonomy terms to populate frontend dropdowns.
     */
    public function getFormOptions(): array
    {
        return [
            'categories'    => $this->getHierarchicalCategoryTerms(self::CATEGORIES),
            'countries'     => $this->countriesDictionary->getAll(),
            'beneficiaries' => $this->getTerms(self::BENEFICIARIES),
        ];
    }

    private function getTerms(string $taxonomy): array
    {
        $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false]);

        if (is_wp_error($terms)) {
            return [];
        }

        return array_map(static fn(WP_Term $term): array => [
            'id'   => $term->term_id,
            'name' => $term->name,
        ], $terms);
    }

    /**
     * Get terms hierarchically (Parent -> Children), both levels sorted by name.
     *
     * One query for the whole taxonomy, grouped here (it used to be one query
     * per parent). Only children are selectable in the form, so a parent
     * without any is left out rather than rendered as an empty group.
     */
    private function getHierarchicalCategoryTerms(string $taxonomy): array
    {
        $terms = get_terms([
            'taxonomy'   => $taxonomy,
            'hide_empty' => false,
            'orderby'    => 'name',
        ]);

        if (is_wp_error($terms)) {
            return [];
        }

        $children = [];
        foreach ($terms as $term) {
            if ($term->parent) {
                $children[$term->parent][] = [
                    'id'   => $term->term_id,
                    'name' => html_entity_decode($term->name),
                ];
            }
        }

        $result = [];
        foreach ($terms as $term) {
            if (!$term->parent && !empty($children[$term->term_id])) {
                $result[] = [
                    'id'       => $term->term_id,
                    'name'     => html_entity_decode($term->name),
                    'children' => $children[$term->term_id],
                ];
            }
        }

        return $result;
    }

    /**
     * Fetch a single opportunity with all ACF fields for editing.
     */
    public function getSingleOpportunity(int $userId, int $postId): ?array
    {
        global $wpdb;

        $post = $this->ownOpportunity($userId, $postId);
        if ($post === null) {
            return null;
        }

        // Helper to safely get array of ints
        $getIntArray = static fn(string $field): array => array_map(intval(...), get_field($field, $postId) ?: []);

        // The view joins the pivot table (wp_opportunity_locations) with the
        // dictionary (wp_katottg).
        $locations = $wpdb->get_results($wpdb->prepare(
            "SELECT code, name_category_oblast as name, level, category
                FROM wp_v_opportunity_search
                WHERE post_id = %d",
            $postId
        ), ARRAY_A);

        // Y-m-d, the HTML5 <input type="date"> wire format.
        $details = $this->detailsRepository->getDates($postId) ?? $this->legacyDates($postId);

        // Map ACF fields to our simplified FormData structure
        // Note: applicant fields are no longer returned - they're auto-filled from profile on save
        return [
            'id'              => $post->ID,
            'title'           => $post->post_title,
            'status'          => $post->post_status,

            // Group 1: Info
            'company'         => get_field('opportunity_company', $postId) ?: '',
            'date_starts'     => $details['date_start'] ?? '',
            'date_ends'       => $details['date_end'] ?? '',
            'category'        => $getIntArray('opportunity_category'),

            'country'         => $this->countriesRepository->getCountryId($postId) ?? '',
            'locations'       => $locations,
            // We keep 'city' just for now in case to not brake things
            'city'            => get_field('city', $postId) ?: '',
            'sourcelink'      => get_field('opportunity_sourcelink', $postId) ?: '',
            'application_form' => get_field('opportunity_application_form', $postId) ?: '',

            // Integers, for the JS .includes() check
            'subcategory'     => $getIntArray('opportunity_subcategory'),
            'beneficiaries'   => $getIntArray('opportunity_beneficiaries'),

            // Group 3: Description
            // Description now stored in post_content (native WordPress column)
            'description'     => $post->post_content,
            'requirements'    => get_field('opportunity_requirements', $postId) ?: '',
            'details'         => get_field('opportunity_details', $postId) ?: '',

            // Document handling
            'document'        => $this->getDocumentData($postId),
        ];
    }

    /**
     * The post, when it is an opportunity of this user's.
     */
    private function ownOpportunity(int $userId, int $postId): ?WP_Post
    {
        $post = get_post($postId);

        return $post instanceof WP_Post && $post->post_type === self::POST_TYPE && (int) $post->post_author === $userId
            ? $post
            : null;
    }

    /**
     * The id of an opportunity's document, 0 without one. The field returns
     * an array or an id, by its settings.
     */
    private function documentId(int $postId): int
    {
        $document = get_field('opportunity_document', $postId);

        return (int) (is_array($document) ? $document['ID'] ?? 0 : $document);
    }

    /**
     * Get document data for an opportunity.
     */
    private function getDocumentData(int $postId): ?array
    {
        $id = $this->documentId($postId);
        if (!$id) {
            return null;
        }

        $url  = wp_get_attachment_url($id);
        $path = get_attached_file($id);
        if (!$url || !$path || !file_exists($path)) {
            return null;
        }

        return [
            'id'        => $id,
            'name'      => basename($path),
            'url'       => $url,
            'size'      => size_format(filesize($path), 2),
            'isPending' => false,
        ];
    }

    /**
     * Save Opportunity (Core Post + ACF Fields).
     *
     * $data holds plain text. WordPress and ACF both strip a level of
     * slashes from what they store, so everything is slashed on its way to
     * them - or a "\" the author typed would be lost.
     *
     * @return int|WP_Error The post's id.
     */
    #[\NoDiscard]
    public function saveOpportunity(array $data, ?int $postId = null): int|WP_Error
    {
        global $wpdb;
        $userId = get_current_user_id();
        // If updating, verify ownership inside the service too.
        if ($postId && $this->ownOpportunity($userId, $postId) === null) {
            return new WP_Error('forbidden', __('Access denied.', 'starwishx'));
        }

        // Validate URL fields — validate() returns the normalized URL or WP_Error
        $fieldErrors = [];
        foreach (['sourcelink', 'application_form'] as $urlField) {
            if (!empty($data[$urlField])) {
                $urlResult = UrlPolicy::validate($data[$urlField]);
                if (is_wp_error($urlResult)) {
                    $fieldErrors[$urlField] = $urlResult->get_error_message();
                } else {
                    $data[$urlField] = $urlResult;
                }
            }
        }
        if (!empty($fieldErrors)) {
            return new WP_Error(
                'invalid_data',
                __('Please correct the highlighted fields.', 'starwishx'),
                ['status' => 422, 'field_errors' => $fieldErrors]
            );
        }

        $id = $postId;
        // The document this save replaces. Deleted only after the COMMIT: a
        // ROLLBACK brings the row back, but not the file.
        $staleDocumentId = 0;

        $wpdb->query('START TRANSACTION');

        try {
            // 1. Prepare Core Post Data
            $postData = [
                'post_type'    => self::POST_TYPE,
                'post_title'   => sanitize_text_field($data['title']),
                'post_content' => sanitize_textarea_field($data['description'] ?? ''),
                'post_author'  => $userId,
            ];

            // Determine Status
            // Logic: Use provided status, or default to 'draft' for new, or preserve for updates.
            // Defense-in-depth: only editors/admins may set 'publish' directly.
            if (!empty($data['status'])) {
                if ($data['status'] === 'publish' && !current_user_can('publish_posts')) {
                    $data['status'] = 'pending';
                }
                $postData['post_status'] = $data['status'];
            } elseif (!$postId) {
                $postData['post_status'] = 'draft';
            }
            // Write Post
            $written = $postId
                ? wp_update_post(wp_slash(['ID' => $postId, ...$postData]), true)
                : wp_insert_post(wp_slash($postData), true);

            // If core post fails, we abort immediately
            if (is_wp_error($written)) {
                throw new \RuntimeException($written->get_error_message());
            }
            $id = $written;

            // 2. Save ACF Fields
            // Note: update_field returns false on failure OR if the value didn't change.
            // We generally trust ACF here, but we could check specifically if needed.

            $fields = [
                // Group 2
                'opportunity_company'          => $data['company'],
                'opportunity_date_starts'      => $data['date_starts'],
                'opportunity_date_ends'        => $data['date_ends'],
                'city'                         => $data['city'],
                'opportunity_sourcelink'       => $data['sourcelink'],
                'opportunity_application_form' => $data['application_form'],
                // Group 3 - the description is the post's content, saved above
                'opportunity_requirements'     => $data['requirements'],
                'opportunity_details'          => $data['details'],
            ];

            // Group 1: Applicant - Auto-fill from user profile
            $user = get_userdata($userId);
            if ($user) {
                $fields += [
                    'opportunity_applicant_name'  => trim($user->first_name . ' ' . $user->last_name),
                    'opportunity_applicant_mail'  => $user->user_email,
                    'opportunity_applicant_phone' => ProfileService::getPhone($userId),
                ];
            }

            foreach ($fields as $name => $value) {
                update_field($name, wp_slash($value), $id);
            }

            // Dual-write: typed storage in wp_opportunity_details.
            // post_meta above stays authoritative until the read-switch
            // migration lands (PR#5) and the backfill (PR#4) has run. Failure
            // here rolls back the whole save — drift is what this change
            // exists to prevent.
            $detailsWritten = $this->detailsRepository->upsertDates(
                $id,
                $data['date_starts'] ?? null,
                $data['date_ends'] ?? null
            );
            if (!$detailsWritten) {
                throw new \RuntimeException('Failed to persist opportunity details row.');
            }

            // Taxonomies: Save to ACF field AND actual WP Taxonomy
            // wp_set_object_terms returns WP_Error or Term IDs
            // Category (Multi/Hierarchical)
            $categories = array_map(intval(...), $data['category'] ?? []);
            update_field('opportunity_category', $categories, $id);
            wp_set_object_terms($id, $categories, self::CATEGORIES);

            // Country — typed storage in wp_opportunity_countries replaces the
            // `country` taxonomy and ACF field. setCountry() is delete-then-
            // insert, atomic inside this transaction. Failure rolls back the
            // entire save (caught below).
            $countryId = (int) ($data['country'] ?? 0);
            $countryWritten = $this->countriesRepository->setCountry(
                $id,
                $countryId > 0 ? $countryId : null
            );
            if (!$countryWritten) {
                throw new \RuntimeException('Failed to persist opportunity country.');
            }

            // Beneficiaries (Multi)
            $beneficiaries = array_map(intval(...), $data['beneficiaries'] ?? []);
            update_field('opportunity_beneficiaries', $beneficiaries, $id);
            wp_set_object_terms($id, $beneficiaries, self::BENEFICIARIES);

            // Handle Document Upload/Removal
            if (isset($data['document_id'])) {
                $staleDocumentId = $this->setDocument($id, (int) $data['document_id'], $userId);
            }

            // Save Locations (Pivot Table)
            if (isset($data['locations']) && is_array($data['locations'])) {
                // A. Clear existing locations for this post
                $wpdb->delete('wp_opportunity_locations', ['post_id' => $id]);

                // B. Extract just the codes from the frontend objects
                $codes = array_column($data['locations'], 'code');

                if (!empty($codes)) {
                    // C. SECURITY: Verify codes exist in database to prevent bad data
                    $placeholders = implode(',', array_fill(0, count($codes), '%s'));

                    // Select only codes that actually exist in dictionary
                    $validCodes = $wpdb->get_col($wpdb->prepare(
                        "SELECT code FROM wp_katottg WHERE code IN ($placeholders)",
                        ...$codes
                    ));

                    // D. Bulk Insert
                    if (!empty($validCodes)) {
                        $values = [];
                        $queryPlaceholders = [];
                        foreach ($validCodes as $code) {
                            array_push($values, $id, $code);
                            $queryPlaceholders[] = "(%d, %s)";
                        }

                        $sql = "INSERT INTO wp_opportunity_locations (post_id, katottg_code) VALUES " . implode(', ', $queryPlaceholders);
                        $wpdb->query($wpdb->prepare($sql, $values));
                    }
                }
            }

            // Validate content completeness before allowing pending status
            if (($data['status'] ?? '') === 'pending') {
                $valid = $this->validateForSubmission($id);
                if (is_wp_error($valid)) {
                    $this->rollBack($id, (int) ($data['document_id'] ?? 0));
                    return $valid;
                }
            }

            $wpdb->query('COMMIT');
        } catch (\Throwable $e) {
            $this->rollBack((int) $id, (int) ($data['document_id'] ?? 0));
            error_log('OpportunitiesService Save Failure: ' . $e->getMessage());

            // Generic message — internal exception text can leak schema/ACF details.
            return new WP_Error(
                'db_transaction_failed',
                __('Could not save opportunity. Please try again.', 'starwishx'),
                ['status' => 500]
            );
        }

        // Saved. Nothing below can undo it any more.
        if ($staleDocumentId > 0) {
            wp_delete_attachment($staleDocumentId, true);
        }
        if (($data['status'] ?? '') === 'pending') {
            $this->announceSubmission($id, $userId);
        }

        return $id;
    }

    /**
     * Undo the open transaction, and drop what the caches hold from it: a
     * persistent object cache would keep serving the undone values.
     *
     * @param int ...$postIds The posts it wrote to; 0 is skipped.
     */
    private function rollBack(int ...$postIds): void
    {
        global $wpdb;

        $wpdb->query('ROLLBACK');
        foreach (array_filter($postIds) as $postId) {
            clean_post_cache($postId);
        }
    }

    /**
     * Attach the uploaded document `$documentId` (0 for none) to an
     * opportunity.
     *
     * @return int The document it replaced, for the caller to delete; 0 when
     *             there was none, or it stays.
     */
    private function setDocument(int $postId, int $documentId, int $userId): int
    {
        $current = $this->documentId($postId);
        if ($documentId === $current) {
            return 0;
        }

        // A. User Removed Document
        if ($documentId === 0) {
            update_field('opportunity_document', '', $postId);
            return $current;
        }

        // B. User Added/Changed Document
        // SECURITY: only the user's own upload, not yet claimed by a post
        $isOwnUpload = (int) get_post_field('post_author', $documentId) === $userId
            && get_post_meta($documentId, '_launchpad_temp_upload', true);
        if (!$isOwnUpload) {
            return 0;
        }

        update_field('opportunity_document', $documentId, $postId);
        wp_update_post(['ID' => $documentId, 'post_parent' => $postId]);
        // Claimed: MediaService::cleanupOrphans() leaves it alone from now on
        delete_post_meta($documentId, '_launchpad_temp_upload');

        return $current;
    }

    /**
     * Tell the editors that an opportunity waits for review.
     */
    private function announceSubmission(int $postId, int $userId): void
    {
        $submittedAt = time();
        update_post_meta($postId, '_sw_pending_submitted_at', $submittedAt);
        do_action('sw_opportunity_pending', $postId, [
            'user_id'      => $userId,
            'submitted_at' => $submittedAt,
        ]);
    }

    /**
     * Update only the status of an opportunity.
     */
    #[\NoDiscard]
    public function updateStatus(int $userId, int $postId, string $newStatus): int|WP_Error
    {
        $post = $this->ownOpportunity($userId, $postId);

        // 1. Validation & Permissions
        if ($post === null) {
            return new WP_Error('forbidden', __('Access denied.', 'starwishx'));
        }

        // 2. Workflow Rules (Logic check)
        // Contributors can only submit 'drafts' for review.
        if ($newStatus === 'pending' && $post->post_status !== 'draft') {
            return new WP_Error('invalid_transition', __('Only drafts can be submitted for review.', 'starwishx'));
        }

        // 3. Content completeness gate — prevent submitting incomplete opportunities
        if ($newStatus === 'pending') {
            $valid = $this->validateForSubmission($postId);
            if (is_wp_error($valid)) {
                return $valid;
            }
        }

        // 4. Atomic Update
        $result = wp_update_post([
            'ID'          => $postId,
            'post_status' => $newStatus,
        ], true);

        if (!is_wp_error($result) && $newStatus === 'pending') {
            $this->announceSubmission($postId, $userId);
        }

        return $result;
    }

    /**
     * Validate that an opportunity has all required fields before submission.
     * Reads from DB to validate actual saved state, not just user input.
     */
    #[\NoDiscard]
    private function validateForSubmission(int $postId): true|WP_Error
    {
        $post = get_post($postId);
        $errors = [];

        // Core fields
        $titleLen = mb_strlen(trim($post->post_title));
        if ($titleLen === 0) {
            $errors['title'] = __('Title is required.', 'starwishx');
        } elseif ($titleLen < self::TITLE_MIN_LENGTH) {
            $errors['title'] = sprintf(
                __('Title must be at least %d characters.', 'starwishx'),
                self::TITLE_MIN_LENGTH
            );
        } elseif ($titleLen > self::TITLE_MAX_LENGTH) {
            $errors['title'] = sprintf(
                /* translators: %d: maximum number of characters */
                __('Title must not exceed %d characters.', 'starwishx'),
                self::TITLE_MAX_LENGTH
            );
        }
        $descLen = mb_strlen(trim($post->post_content));
        if ($descLen === 0) {
            $errors['description'] = __('Description is required.', 'starwishx');
        } elseif ($descLen < self::DESCRIPTION_MIN_LENGTH) {
            $errors['description'] = sprintf(
                __('Description must be at least %d characters.', 'starwishx'),
                self::DESCRIPTION_MIN_LENGTH
            );
        }

        // ACF fields
        $companyLen = mb_strlen(trim((string) get_field('opportunity_company', $postId)));
        if ($companyLen === 0) {
            $errors['company'] = __('Company is required.', 'starwishx');
        } elseif ($companyLen < self::COMPANY_MIN_LENGTH) {
            $errors['company'] = sprintf(
                __('Company must be at least %d characters.', 'starwishx'),
                self::COMPANY_MIN_LENGTH
            );
        }
        if (!get_field('opportunity_sourcelink', $postId)) {
            $errors['sourcelink'] = __('Source link is required.', 'starwishx');
        }

        // Taxonomy: at least one category-oportunities term
        $terms = wp_get_object_terms($postId, self::CATEGORIES, ['fields' => 'ids']);
        if (empty($terms) || is_wp_error($terms)) {
            $errors['category'] = __('At least one category is required.', 'starwishx');
        }

        // Taxonomy: at least one beneficiary
        $beneficiaries = wp_get_object_terms($postId, self::BENEFICIARIES, ['fields' => 'ids']);
        if (empty($beneficiaries) || is_wp_error($beneficiaries)) {
            $errors['beneficiaries'] = __('At least one beneficiary type is required.', 'starwishx');
        }

        if ($errors) {
            return new WP_Error(
                'incomplete_opportunity',
                __('Please fill in all required fields before submitting for review.', 'starwishx'),
                ['status' => 422, 'field_errors' => $errors]
            );
        }

        return true;
    }

    /**
     * Location autocomplete, against the view with the pre-formatted names.
     *
     * @param string     $search The start of a place's name.
     * @param array<int> $levels 1 oblast, 2 raion, 3 hromada, 4-5 settlements; none for all.
     */
    public function searchKatottg(string $search, array $levels = []): array
    {
        global $wpdb;

        // The start of the name only, so MySQL can use the index.
        $params = [$wpdb->esc_like($search) . '%'];

        $sql = "SELECT code, name_category_oblast as name, level, category_short as category
                FROM wp_v_katottg_search
                WHERE name LIKE %s";

        if ($levels) {
            $placeholders = implode(',', array_fill(0, count($levels), '%d'));
            $sql         .= " AND level IN ($placeholders)";
            $params       = [...$params, ...array_map(intval(...), array_values($levels))];
        }

        // Limit results for performance
        $sql .= " ORDER BY level ASC, name ASC LIMIT 10";

        return $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
    }
}
