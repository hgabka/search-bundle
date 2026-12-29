<?php

namespace Hgabka\SearchBundle\Tests\Frontend;

use Hgabka\SearchBundle\Frontend\SearchService;
use Hgabka\SearchBundle\Tests\Fixtures\CollectingEngine;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

use const PHP_INT_MAX;

/**
 * @coversNothing
 */
class SearchServiceTest extends TestCase
{
    /**
     * @throws InvalidArgumentException
     */
    public function testEmptyTermFindsNothing(): void
    {
        $result = new SearchService(new CollectingEngine())->search("  \t ", 'hu');

        self::assertSame(0, $result->total);
        self::assertSame('', $result->query->term);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testPageFromTheRequestIsKeptInRange(): void
    {
        $service = new SearchService(new CollectingEngine());

        self::assertSame(1, $service->search('', 'hu', -5)->query->page);
        self::assertSame(SearchService::MAX_PAGE, $service->search('', 'hu', PHP_INT_MAX)->query->page);
    }
}
