<?php

namespace Hgabka\SearchBundle\Tests\Controller;

use Hgabka\SearchBundle\Controller\SearchApiController;
use Hgabka\SearchBundle\Frontend\SearchServiceInterface;
use Hgabka\SearchBundle\Query\SearchHit;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Query\SearchResult;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * @coversNothing
 */
class SearchApiControllerTest extends TestCase
{
    public function testTheHits(): void
    {
        $service = $this->createStub(SearchServiceInterface::class);
        $service->method('search')->willReturnCallback(static fn (string $term, string $lang, int $page, int $limit): SearchResult => new SearchResult(new SearchQuery($term, lang: $lang, page: $page, limit: $limit), [new SearchHit('1', 'page', $lang, 'Title', '/title')], 11));

        $response = new SearchApiController($service)->search(Request::create('/?q=title&limit=500&page[]=x'), 'hu');
        $data = json_decode((string) $response->getContent(), true);

        $this->assertSame('/title', $data['hits'][0]['url']);
        $this->assertSame(1, $data['page'], 'an array where a number belongs is not an error');
        $this->assertSame(1, $data['pages'], 'the limit is at most 50');
    }

    public function testASearchServerThatIsDownIsA503(): void
    {
        $service = $this->createStub(SearchServiceInterface::class);
        $service->method('search')->willThrowException(new RuntimeException('down'));

        $this->expectException(ServiceUnavailableHttpException::class);

        new SearchApiController($service)->search(Request::create('/?q=x'), 'hu');
    }
}
