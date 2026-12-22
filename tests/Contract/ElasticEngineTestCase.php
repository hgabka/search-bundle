<?php

namespace Hgabka\SearchBundle\Tests\Contract;

use Hgabka\SearchBundle\Document\SearchDocument;
use Hgabka\SearchBundle\Engine\RebuildableEngineInterface;
use Hgabka\SearchBundle\Query\SearchQuery;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * What the engines with the query language of Elasticsearch do beyond the contract.
 */
abstract class ElasticEngineTestCase extends SearchEngineContractTestCase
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
     * @throws Throwable
     */
    public function testARebuildReplacesEverythingAndAFailedOneNothing(): void
    {
        $engine = $this->engine;
        self::assertInstanceOf(RebuildableEngineInterface::class, $engine);

        $engine->rebuild([new SearchDocument('page:7:de', 'page', 'de', 'Neu')]);
        self::assertSame(['page:7:de'], array_column($engine->search(new SearchQuery(''))->hits, 'id'));

        try {
            $engine->rebuild((static function (): iterable {
                yield new SearchDocument('page:8:de', 'page', 'de', 'Halb');

                throw new RuntimeException('source failed');
            })());
            self::fail('The exception of the source has to come out.');
        } catch (RuntimeException) {
        }

        self::assertSame(['page:7:de'], array_column($engine->search(new SearchQuery(''))->hits, 'id'));
    }
}
