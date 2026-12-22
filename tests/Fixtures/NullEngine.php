<?php

namespace Hgabka\SearchBundle\Tests\Fixtures;

use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Query\SearchResult;

readonly class NullEngine implements SearchEngineInterface
{
    public static function getName(): string
    {
        return 'null';
    }

    public function index(iterable $documents): void
    {
    }

    public function delete(array $ids): void
    {
    }

    public function clear(?string $type = null, ?string $lang = null): void
    {
    }

    public function search(SearchQuery $query): SearchResult
    {
        return new SearchResult($query);
    }
}
