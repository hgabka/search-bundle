<?php

namespace Hgabka\SearchBundle\Frontend;

use Hgabka\SearchBundle\Query\SearchResult;
use InvalidArgumentException;

/**
 * The search of a visitor. A project changes it by the events, or by decorating this service.
 */
interface SearchServiceInterface
{
    /**
     * @param array<string, list<string>> $filters facet name => chosen values
     * @param list<string>                $facets  the facets to count
     *
     * @throws InvalidArgumentException when the limit is out of range
     */
    public function search(string $term, string $lang, int $page = 1, int $limit = 10, array $filters = [], array $facets = []): SearchResult;
}
