<?php

namespace Hgabka\SearchBundle\Engine;

use Hgabka\SearchBundle\Document\SearchDocument;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Query\SearchResult;

/**
 * The store of the documents. A service implementing it is registered under its name, the config chooses one (hgabka_search.engine).
 */
interface SearchEngineInterface
{
    /**
     * The name the config refers to, e.g. "solr".
     */
    public static function getName(): string;

    /**
     * Adds the documents; a document with the same id is replaced.
     *
     * @param iterable<SearchDocument> $documents
     */
    public function index(iterable $documents): void;

    /**
     * Removes the documents; an unknown id is not an error.
     *
     * @param list<string> $ids
     */
    public function delete(array $ids): void;

    /**
     * Removes every document, or those of one type and/or language.
     */
    public function clear(?string $type = null, ?string $lang = null): void;

    public function search(SearchQuery $query): SearchResult;
}
