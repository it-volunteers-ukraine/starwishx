<?php
// file: inc/listing/Filters/LocationsFilterSimple.php
declare(strict_types=1);

namespace Listing\Filters;

use Listing\Services\ListingService;

/**
 * Location Filter using wp_v_opportunity_search view.
 * 
 * Architecture: Uses posts_clauses hook to inject SQL subquery,
 * avoiding large ID arrays in PHP memory.
 */
final class LocationsFilterSimple extends AbstractFilter
{
    private const string VIEW_NAME = 'wp_v_opportunity_search';

    /**
     * Stores the search term for the posts_clauses hook.
     * Set in applyQuery(), consumed in injectLocationSubquery().
     */
    private ?string $searchTerm = null;

    #[\Override]
    public function getId(): string
    {
        return 'location';
    }

    #[\Override]
    public function getLabel(): string
    {
        return __('Location', 'starwishx');
    }

    /**
     * Register the posts_clauses hook to inject location filtering.
     * The actual SQL is built in injectLocationSubquery().
     */
    #[\Override]
    public function applyQuery(array $args, mixed $value): array
    {
        if (empty($value)) {
            return $args;
        }

        $this->searchTerm = sanitize_text_field($value);
        add_filter('posts_clauses', [$this, 'injectLocationSubquery'], 10, 2);

        return $args;
    }

    /**
     * Injects a SQL subquery into WP_Query via posts_clauses.
     * 
     * This runs entirely in MySQL — no PHP memory for large ID sets.
     * 
     * @param array $clauses SQL clauses from WP_Query
     * @param \WP_Query $query The current query
     * @return array Modified clauses
     */
    public function injectLocationSubquery(array $clauses, \WP_Query $query): array
    {
        if (empty($this->searchTerm)) {
            return $clauses;
        }

        // Just additional guard
        // Only inject for opportunity queries (prevent pollution of unrelated queries)
        if ($query->get('post_type') !== 'opportunity') {
            return $clauses;
        }

        global $wpdb;

        // Build subquery: search by location name in the view
        $subquery = $wpdb->prepare(
            "SELECT DISTINCT post_id FROM " . self::VIEW_NAME . " WHERE name_category_oblast LIKE %s",
            '%' . $wpdb->esc_like($this->searchTerm) . '%'
        );

        // Inject as WHERE IN (subquery)
        $clauses['where'] .= " AND {$wpdb->posts}.ID IN ({$subquery})";

        // Clean up: remove hook after single use to prevent double execution
        remove_filter('posts_clauses', [$this, 'injectLocationSubquery'], 10);
        $this->searchTerm = null;

        return $clauses;
    }

    /**
     * Get facet data for initial SSR render.
     * Returns top locations by post count.
     */
    #[\Override]
    public function getFacetData(array $current_query_results): array
    {
        global $wpdb;

        // Get top 15 locations with most opportunities
        $sql = "
            SELECT 
                code as id,
                name_category_oblast as label,
                COUNT(DISTINCT post_id) as count
            FROM " . self::VIEW_NAME . "
            GROUP BY code, name_category_oblast
            ORDER BY count DESC
            LIMIT 15
        ";

        $results = $wpdb->get_results($sql);

        return array_map(static fn(object $row): array => [
            'id'    => $row->id,
            'label' => $row->label,
            'count' => (int) $row->count,
        ], $results);
    }

    /**
     * Renders the location search input; typing filters the results directly.
     */
    #[\Override]
    protected function renderContent(): string
    {
        $this->startBuffer();
?>
        <div class="filter-search-box">
            <input
                type="search"
                class="filter-search-input"
                aria-labelledby="filter-title-<?php echo esc_attr($this->getId()); ?>"
                maxlength="<?php echo ListingService::LOCATION_MAX_LENGTH; ?>"
                placeholder="<?php esc_attr_e('City, Raion, Oblast...', 'starwishx'); ?>"
                data-wp-bind--value="state.query.location"
                data-wp-on--input="actions.filters.updateLocationSearch">
        </div>
<?php
        return $this->endBuffer();
    }
}
