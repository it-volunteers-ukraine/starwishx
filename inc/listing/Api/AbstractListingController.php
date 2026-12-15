<?php
// file: inc/listing/Api/AbstractListingController.php
declare(strict_types=1);

namespace Listing\Api;

use Shared\Core\AbstractApiController;
use Shared\Http\QueryStringParser;
use WP_REST_Request;

/**
 * Base controller for Public Listing endpoints.
 */
abstract class AbstractListingController extends AbstractApiController
{
    /**
     * The versioned namespace for the Listing API.
     */
    #[\Override]
    protected $namespace = 'listing/v1';

    /**
     * Permission Callback: Allows public access to search.
     *
     * Guests' requests carry no nonce (fetchJson() in
     * inc/listing/Assets/utils.ts), so they never meet core's nonce check -
     * no 403 when the page that made the request is a day old or came from a
     * cache. Logged-in users' searches send the favorites nonce: the
     * "Favorites" filter and its count are per user (FavoritesFilter), and
     * when that nonce has expired the client carries on as a guest
     * (fetchResults() in inc/listing/Assets/grid/actions.ts).
     */
    public function publicAccess(WP_REST_Request $request): bool
    {
        return true;
    }

    /**
     * The request's raw query parameters, repeated keys kept as lists:
     *   ?category=1&category=2  →  ['category' => ['1', '2']]
     *
     * Read from the raw QUERY_STRING because WP_REST_Request::get_params()
     * keeps only the last of repeated keys without [] notation. Nothing is
     * cast or capped here: ListingQuery::fromRaw() does that, the same way
     * for the REST search and the page load.
     */
    protected function getFilterParams(WP_REST_Request $request): array
    {
        $params = QueryStringParser::fromServer();

        // Strip framework internals that are not filter keys
        unset($params['_locale'], $params['_wpnonce']);

        return $params;
    }
}
