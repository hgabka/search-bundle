<?php

namespace Hgabka\SearchBundle\Query;

final readonly class SearchResult
{
    /**
     * @param list<SearchHit>                   $hits   the hits of the asked page
     * @param int                               $total  the number of every hit
     * @param array<string, array<string, int>> $facets facet name => value => number of hits
     */
    public function __construct(
        public SearchQuery $query,
        public array $hits = [],
        public int $total = 0,
        public array $facets = [],
        public ?string $suggestion = null,
    ) {
    }

    public function pageCount(): int
    {
        return (int) ceil($this->total / $this->query->limit);
    }
}
