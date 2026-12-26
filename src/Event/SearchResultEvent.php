<?php

namespace Hgabka\SearchBundle\Event;

use Hgabka\SearchBundle\Query\SearchResult;

/**
 * After the engine searched: a listener may replace the result (e.g. put a chosen hit to the front).
 */
final class SearchResultEvent
{
    public function __construct(public SearchResult $result)
    {
    }
}
