<?php

namespace Hgabka\SearchBundle\Tests\Query;

use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Query\SearchResult;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SearchQuery::class)]
#[CoversClass(SearchResult::class)]
final class SearchQueryTest extends TestCase
{
    public function testTheTermIsCleaned(): void
    {
        self::assertSame('alma fa', new SearchQuery("  alma \n\t\0 fa  ")->term);
        self::assertSame('', new SearchQuery("\xB1\x31")->term);
        self::assertSame(255, mb_strlen(new SearchQuery(str_repeat('á', 300))->term));
    }

    public function testPaging(): void
    {
        $query = new SearchQuery('a', page: 3, limit: 20);

        self::assertSame(40, $query->offset());
        self::assertSame(3, new SearchResult($query, total: 41)->pageCount());
        self::assertSame(0, new SearchResult($query)->pageCount());
    }

    public function testThePageStartsFromOne(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SearchQuery('a', page: 0);
    }

    public function testTheLimitHasAMaximum(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SearchQuery('a', limit: 201);
    }
}
