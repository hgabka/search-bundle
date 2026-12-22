<?php

namespace Hgabka\SearchBundle\Tests\Engine;

use Hgabka\SearchBundle\Document\SearchDocument;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Engine\Solr\SolrClientFactory;
use Hgabka\SearchBundle\Engine\Solr\SolrEngine;
use Hgabka\SearchBundle\Highlight\Highlighter;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Tests\Contract\SearchEngineContractTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use Solarium\Exception\ExceptionInterface;

/**
 * Needs a Solr core made of the configset of the bundle, its documents are removed:
 * SEARCH_TEST_SOLR_URL=http://localhost:8983 (core "test", or SEARCH_TEST_SOLR_CORE)
 */
#[CoversClass(SolrEngine::class)]
final class SolrEngineTest extends SearchEngineContractTestCase
{
    /**
     * @throws InvalidArgumentException
     */
    public function testHungarianAndEnglishWordsAreStemmed(): void
    {
        $this->engine->index([
            new SearchDocument('page:5:hu', 'page', 'hu', 'Régi épületek', content: 'Házakban'),
            new SearchDocument('page:5:en', 'page', 'en', 'Running shoes'),
        ]);

        self::assertSame(['page:5:hu'], array_column($this->engine->search(new SearchQuery('házhoz', lang: 'hu'))->hits, 'id'));
        self::assertSame(['page:5:en'], array_column($this->engine->search(new SearchQuery('runs shoe', lang: 'en'))->hits, 'id'));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testTheHighlightsAreSafeHtml(): void
    {
        $this->engine->index([new SearchDocument('page:6:hu', 'page', 'hu', '<b>Szilva</b>', content: '<script>x</script> szilvák')]);

        $hit = $this->engine->search(new SearchQuery('szilva'))->hits[0];

        self::assertStringContainsString('<mark>', (string) $hit->titleHighlight);
        self::assertStringNotContainsString('<b>', (string) $hit->titleHighlight);
        self::assertStringContainsString('<mark>', (string) $hit->textHighlight);
        self::assertStringNotContainsString('<script>', (string) $hit->textHighlight);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ExceptionInterface
     */
    protected function createEngine(): SearchEngineInterface
    {
        $url = getenv('SEARCH_TEST_SOLR_URL');
        if (false === $url || '' === $url) {
            self::markTestSkipped('SEARCH_TEST_SOLR_URL is not set.');
        }

        $engine = new SolrEngine(SolrClientFactory::create($url, getenv('SEARCH_TEST_SOLR_CORE') ?: 'test'), new Highlighter());
        $engine->clear();

        return $engine;
    }
}
