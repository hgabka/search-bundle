<?php

namespace Hgabka\SearchBundle\Suggest;

/**
 * What the search field offers while the visitor types. A project replaces it by aliasing this interface to its own service.
 */
interface SuggesterInterface
{
    /**
     * @return list<Suggestion>
     */
    public function suggest(string $term, string $lang, int $limit): array;
}
