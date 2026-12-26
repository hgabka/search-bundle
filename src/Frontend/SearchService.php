<?php

namespace Hgabka\SearchBundle\Frontend;

use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Event\SearchEvent;
use Hgabka\SearchBundle\Event\SearchResultEvent;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Query\SearchResult;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The search of a visitor: what comes from the request is never refused.
 */
readonly class SearchService implements SearchServiceInterface
{
    public const int MAX_PAGE = 1000;

    public function __construct(private SearchEngineInterface $engine, private ?EventDispatcherInterface $dispatcher = null)
    {
    }

    /**
     * An empty term without filters finds nothing here: a search page is not a list of the whole site.
     */
    public function search(string $term, string $lang, int $page = 1, int $limit = 10, array $filters = [], array $facets = []): SearchResult
    {
        $query = new SearchQuery($term, lang: $lang, filters: $filters, facets: $facets, page: max(1, min($page, self::MAX_PAGE)), limit: $limit);
        // decided by what the visitor asked: a filter added by a listener must not list the whole site
        if ('' === $query->term && [] === $filters) {
            return new SearchResult($query);
        }

        $event = new SearchEvent($query);
        $this->dispatcher?->dispatch($event);

        $found = $this->engine->search($event->query);
        $result = new SearchResult($query, $found->hits, $found->total, $found->facets, $found->suggestion);

        $resultEvent = new SearchResultEvent($result);
        $this->dispatcher?->dispatch($resultEvent);

        return $resultEvent->result;
    }
}
