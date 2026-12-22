<?php

namespace Hgabka\SearchBundle\Frontend;

use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Query\SearchResult;
use InvalidArgumentException;

/**
 * The search of a visitor: what comes from the request is never refused.
 */
final readonly class SearchService
{
    public const int MAX_PAGE = 1000;

    public function __construct(private SearchEngineInterface $engine)
    {
    }

    /**
     * An empty term without filters finds nothing here: a search page is not a list of the whole site.
     *
     * @param array<string, list<string>> $filters facet name => chosen values
     * @param list<string>                $facets  the facets to count
     *
     * @throws InvalidArgumentException when the limit is out of range
     */
    public function search(string $term, string $lang, int $page = 1, int $limit = 10, array $filters = [], array $facets = []): SearchResult
    {
        $query = new SearchQuery($term, lang: $lang, filters: $filters, facets: $facets, page: max(1, min($page, self::MAX_PAGE)), limit: $limit);

        return '' === $query->term && [] === $filters ? new SearchResult($query) : $this->engine->search($query);
    }
}
