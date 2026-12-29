<?php

namespace Hgabka\SearchBundle\Tests\Controller;

use Hgabka\SearchBundle\Controller\SearchPageController;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Frontend\SearchService;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Query\SearchResult;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;

/**
 * @coversNothing
 */
class SearchPageControllerTest extends TestCase
{
    /**
     * @throws InvalidArgumentException
     * @throws BadRequestException
     */
    public function testResultOfTheQueryStringIsInTheRenderContext(): void
    {
        $engine = $this->createStub(SearchEngineInterface::class);
        $engine->method('search')->willReturnCallback(static fn (SearchQuery $query): SearchResult => new SearchResult($query, total: 25));
        $request = new Request(['q' => ' alma ', 'page' => '2']);
        $request->setLocale('hu');
        $request->attributes->set('_renderContext', ['other' => 1]);

        new SearchPageController(new SearchService($engine), 5)->service($request);

        $context = $request->attributes->all('_renderContext');
        self::assertSame(1, $context['other']);
        self::assertSame('alma', $context['search_term']);
        self::assertSame(['hu', 2, 5], [$context['search_result']->query->lang, $context['search_result']->query->page, $context['search_result']->query->limit]);
    }

    /**
     * @throws InvalidArgumentException
     * @throws BadRequestException
     */
    public function testArraysInTheQueryStringAreIgnored(): void
    {
        $request = new Request(['q' => ['a'], 'page' => ['b']]);

        new SearchPageController(new SearchService($this->createStub(SearchEngineInterface::class)))->service($request);

        self::assertSame('', $request->attributes->all('_renderContext')['search_term']);
    }

    /**
     * @throws InvalidArgumentException
     * @throws BadRequestException
     */
    public function testFailingEngineLeavesNoResult(): void
    {
        $engine = $this->createStub(SearchEngineInterface::class);
        $engine->method('search')->willThrowException(new RuntimeException('down'));
        $request = new Request(['q' => 'alma']);

        new SearchPageController(new SearchService($engine))->service($request);

        $context = $request->attributes->all('_renderContext');
        self::assertNull($context['search_result']);
        self::assertSame('alma', $context['search_term']);
    }
}
