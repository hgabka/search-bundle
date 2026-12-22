<?php

namespace Hgabka\SearchBundle\Tests\Fixtures;

use ArrayObject;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Query\SearchResult;

/**
 * Only notes what it was asked to do.
 */
final readonly class CollectingEngine implements SearchEngineInterface
{
    /** @var ArrayObject<int, string> */
    public ArrayObject $calls;

    public function __construct()
    {
        $this->calls = new ArrayObject();
    }

    public static function getName(): string
    {
        return 'collecting';
    }

    public function index(iterable $documents): void
    {
        foreach ($documents as $document) {
            $this->calls[] = 'index ' . $document->id;
        }
    }

    public function delete(array $ids): void
    {
        $this->calls[] = 'delete ' . implode(' ', $ids);
    }

    public function clear(?string $type = null, ?string $lang = null): void
    {
        $this->calls[] = 'clear ' . $type . ' ' . $lang;
    }

    public function search(SearchQuery $query): SearchResult
    {
        return new SearchResult($query);
    }
}
