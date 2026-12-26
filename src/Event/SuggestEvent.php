<?php

namespace Hgabka\SearchBundle\Event;

use Hgabka\SearchBundle\Suggest\Suggestion;

/**
 * The suggestions of the search field: a listener may add, remove or reorder them.
 */
final class SuggestEvent
{
    /**
     * @param array<array-key, Suggestion> $suggestions the keys do not matter
     */
    public function __construct(public readonly string $term, public readonly string $lang, public array $suggestions)
    {
    }
}
