<?php

namespace Hgabka\SearchBundle\Log;

/**
 * Notes what the visitors search. A project replaces it by aliasing this interface to its own service.
 */
interface SearchLoggerInterface
{
    public function log(string $term, string $lang, int $results): void;
}
