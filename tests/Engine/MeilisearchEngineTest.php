<?php

namespace Hgabka\SearchBundle\Tests\Engine;

use Meilisearch\Exceptions\ExceptionInterface;
use Hgabka\SearchBundle\Document\SearchDocument;
use Hgabka\SearchBundle\Engine\Meilisearch\MeilisearchClientFactory;
use Hgabka\SearchBundle\Engine\Meilisearch\MeilisearchEngine;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Highlight\Highlighter;
use Hgabka\SearchBundle\Query\SearchHit;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Tests\Contract\SearchEngineContractTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Throwable;

/**
 * Against a real Meilisearch: SEARCH_TEST_MEILISEARCH_URL and SEARCH_TEST_MEILISEARCH_KEY. It removes the
 * indexes "hg_search_test*".
 */
#[CoversClass(MeilisearchEngine::class)]
final class MeilisearchEngineTest extends SearchEngineContractTestCase
{
    /**
     * @throws Throwable
     */
    public function testARebuildReplacesEverything(): void
    {
        $engine = $this->engine;
        self::assertInstanceOf(MeilisearchEngine::class, $engine);

        $engine->rebuild([new SearchDocument('page:5:hu', 'page', 'hu', 'Szilva')]);

        self::assertSame(['page:5:hu'], $this->found(new SearchQuery('')));
    }

    /**
     * @throws Throwable
     */
    public function testAFailedRebuildKeepsTheOldContent(): void
    {
        $engine = $this->engine;
        self::assertInstanceOf(MeilisearchEngine::class, $engine);

        try {
            $engine->rebuild((static function (): iterable {
                yield new SearchDocument('page:5:hu', 'page', 'hu', 'Szilva');

                throw new RuntimeException('broken source');
            })());
            self::fail('The error of the source is passed on.');
        } catch (RuntimeException $e) {
            self::assertSame('broken source', $e->getMessage());
        }

        self::assertCount(4, $this->found(new SearchQuery('')));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testEveryWordMayBeABeginning(): void
    {
        self::assertSame(['page:1:hu', 'product:1:hu'], $this->found(new SearchQuery('almaf metsz')));
        self::assertSame(['page:1:hu'], $this->found(new SearchQuery('kert dolg')));
    }

    /**
     * @throws InvalidArgumentException
     * @throws ExceptionInterface
     * @throws RuntimeException
     */
    public function testATypoIsForgivenWithTypoTolerance(): void
    {
        self::assertSame([], $this->found(new SearchQuery('körtefo')));

        // the same content, the setting comes with a rebuild
        $this->engine = $this->engine(true);
        $this->engine->index([new SearchDocument('page:2:hu', 'page', 'hu', 'Körtefa ültetése')]);

        self::assertSame(['page:2:hu'], $this->found(new SearchQuery('körtefo')));
    }

    /**
     * Without typo tolerance: the contract expects the words as they are.
     *
     * @throws Throwable
     */
    protected function createEngine(): SearchEngineInterface
    {
        return $this->engine(false);
    }

    /**
     * @throws Throwable
     */
    private function engine(bool $typoTolerance): MeilisearchEngine
    {
        $url = getenv('SEARCH_TEST_MEILISEARCH_URL');
        if (false === $url) {
            self::markTestSkipped('SEARCH_TEST_MEILISEARCH_URL is not set.');
        }

        $engine = new MeilisearchEngine(MeilisearchClientFactory::create($url, getenv('SEARCH_TEST_MEILISEARCH_KEY') ?: null), new Highlighter(), 'hg_search_test', $typoTolerance);
        $engine->rebuild([]);

        return $engine;
    }

    /**
     * @return list<string>
     *
     * @throws InvalidArgumentException
     */
    private function found(SearchQuery $query): array
    {
        $ids = array_map(static fn (SearchHit $hit): string => $hit->id, $this->engine->search($query)->hits);
        sort($ids);

        return $ids;
    }
}
