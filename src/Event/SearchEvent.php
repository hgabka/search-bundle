<?php

namespace Hgabka\SearchBundle\Event;

use Hgabka\SearchBundle\Query\SearchQuery;

/**
 * Before the engine searches: a listener may replace the query (synonyms, a filter of every search, another order).
 * The result keeps the query of the visitor, so what is added here does not show up in the links of the page.
 */
final class SearchEvent
{
    public function __construct(public SearchQuery $query)
    {
    }
}
