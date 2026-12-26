<?php

namespace Hgabka\SearchBundle\Event;

/**
 * A search is about to be written into the log: a listener may change the term, or set it to null to leave it out.
 */
final class SearchLogEvent
{
    public function __construct(public ?string $term, public readonly string $lang, public readonly int $results)
    {
    }
}
