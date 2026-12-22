<?php

namespace Hgabka\SearchBundle\Tests\Contract;

use InvalidArgumentException;
use DateTimeImmutable;
use Hgabka\SearchBundle\Document\SearchDocument;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Query\SearchHit;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Query\SearchSort;
use PHPUnit\Framework\TestCase;

/**
 * What every engine has to do. An engine extends it and gives an empty engine of its own.
 */use Throwable;

abstract class SearchEngineContractTestCase extends TestCase
{
    protected SearchEngineInterface $engine;

    /**
     * @throws InvalidArgumentException
     */
    protected function setUp(): void
    {
        $this->engine = $this->createEngine();
        $this->engine->index([
            new SearchDocument('page:1:hu', 'page', 'hu', 'Almafák metszése', content: 'A kertben télen kell dolgozni.', url: '/hu/alma', date: new DateTimeImmutable('2026-01-10 12:00:00'), facets: ['tag' => ['kert', 'tél']]),
            new SearchDocument('page:2:hu', 'page', 'hu', 'Körtefa ültetése', summary: 'Ősszel a legjobb.', content: 'Az almafa mellé is ültethető.', date: new DateTimeImmutable('2026-03-10 12:00:00'), facets: ['tag' => ['kert', 'ősz']]),
            new SearchDocument('page:1:en', 'page', 'en', 'Pruning apple trees', content: 'Work in the garden.', facets: ['tag' => ['garden']]),
            new SearchDocument('product:1:hu', 'product', 'hu', 'Metszőolló', content: 'Éles penge az almafához.', facets: ['tag' => ['szerszám']]),
        ]);
    }

    abstract protected function createEngine(): SearchEngineInterface;

    /**
     * @throws Throwable
     */
    public function testNothingToIndexOrDeleteIsFine(): void
    {
        $engine = $this->createEngine();
        $engine->index([]);
        $engine->delete([]);

        $this->expectNotToPerformAssertions();
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testWordsAreFoundByTheirBeginningWithoutCaseAndAccents(): void
    {
        self::assertSame(['page:1:hu', 'page:2:hu', 'product:1:hu'], $this->sortedIds(new SearchQuery('ALMAFA')));
        self::assertSame(['page:1:hu'], $this->sortedIds(new SearchQuery('metszes')));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testEveryWordHasToBeFound(): void
    {
        self::assertSame(['page:2:hu'], $this->sortedIds(new SearchQuery('almafa körte')));
        self::assertSame([], $this->sortedIds(new SearchQuery('almafa banán')));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testShortWordsAndStopwordsAreFound(): void
    {
        self::assertSame(['page:2:hu'], $this->sortedIds(new SearchQuery('az ültet')));
        self::assertSame(['page:1:en'], $this->sortedIds(new SearchQuery('the garden')));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testOperatorsAndWildcardsOfTheVisitorDoNothing(): void
    {
        self::assertSame(['page:1:hu', 'page:2:hu', 'product:1:hu'], $this->sortedIds(new SearchQuery('+almafa* -"')));
        self::assertSame([], $this->sortedIds(new SearchQuery('%')));
        self::assertSame([], $this->sortedIds(new SearchQuery("'; DROP TABLE hg_search_document; --")));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testAnyWordOfAnOrGroup(): void
    {
        foreach (['körte OR penge', 'körte VAGY penge', 'körte|penge', 'körte | penge'] as $term) {
            self::assertSame(['page:2:hu', 'product:1:hu'], $this->sortedIds(new SearchQuery($term)), $term);
        }
        self::assertSame(['product:1:hu'], $this->sortedIds(new SearchQuery('metsző körte OR penge')));
        self::assertSame([], $this->sortedIds(new SearchQuery('körte vagy penge')));
    }

    /**
     * The words that are operators in the query language of some engines.
     *
     * @throws InvalidArgumentException
     */
    public function testOperatorWordsAreWords(): void
    {
        $this->engine->index([new SearchDocument('page:8:hu', 'page', 'hu', 'Words', content: 'and or not to')]);

        foreach (['or', 'OR', 'and', 'AND', 'not', 'NOT', 'to', 'TO', 'words or and'] as $term) {
            self::assertContains('page:8:hu', $this->ids(new SearchQuery($term)), $term);
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testATitleHitAndTheBoostCount(): void
    {
        self::assertSame('page:1:hu', $this->ids(new SearchQuery('almafa'))[0]);

        $this->engine->index([new SearchDocument('product:1:hu', 'product', 'hu', 'Metszőolló', content: 'Éles penge az almafához.', boost: 10.0)]);

        self::assertSame('product:1:hu', $this->ids(new SearchQuery('almafa'))[0]);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testLanguageAndTypes(): void
    {
        self::assertSame(['page:1:en'], $this->sortedIds(new SearchQuery('', lang: 'en')));
        self::assertSame(['product:1:hu'], $this->sortedIds(new SearchQuery('almafa', types: ['product'])));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testFiltersAreAnyValueOfEveryFacet(): void
    {
        self::assertSame(['page:1:hu', 'page:2:hu'], $this->sortedIds(new SearchQuery('', filters: ['tag' => ['tél', 'ősz']])));
        self::assertSame(['page:2:hu'], $this->sortedIds(new SearchQuery('almafa', filters: ['tag' => ['ősz']])));
        self::assertSame([], $this->sortedIds(new SearchQuery('', filters: ['tag' => ['ősz'], 'other' => ['x']])));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testTheCountsOfAFacetLeaveItsOwnFilterOut(): void
    {
        $result = $this->engine->search(new SearchQuery('', lang: 'hu', filters: ['tag' => ['ősz']], facets: ['tag', 'other']));

        self::assertSame(1, $result->total);
        self::assertEquals(['kert' => 2, 'szerszám' => 1, 'tél' => 1, 'ősz' => 1], $result->facets['tag']);
        self::assertSame('kert', array_key_first($result->facets['tag']));
        self::assertSame([], $result->facets['other']);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testPagesAndTheDateOrder(): void
    {
        $query = new SearchQuery('', lang: 'hu', page: 1, limit: 2, sort: SearchSort::Date);

        self::assertSame(['page:2:hu', 'page:1:hu'], $this->ids($query));
        self::assertSame(3, $this->engine->search($query)->total);
        // the one without a date is the last
        self::assertSame(['product:1:hu'], $this->ids(new SearchQuery('', lang: 'hu', page: 2, limit: 2, sort: SearchSort::Date)));
        self::assertSame([], $this->ids(new SearchQuery('', lang: 'hu', page: 3, limit: 2)));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testTheHitHasTheDataAndTheHighlights(): void
    {
        $hit = $this->hits(new SearchQuery('almafa', lang: 'hu', types: ['page']))[0];

        self::assertSame('Almafák metszése', $hit->title);
        self::assertSame('/hu/alma', $hit->url);
        self::assertSame('page', $hit->type);
        self::assertSame('hu', $hit->lang);
        self::assertEquals(new DateTimeImmutable('2026-01-10 12:00:00'), $hit->date);
        self::assertSame('<mark>Almafák</mark> metszése', $hit->titleHighlight);
        self::assertSame('A kertben télen kell dolgozni.', $hit->textHighlight);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testIndexingAgainReplaces(): void
    {
        $this->engine->index([new SearchDocument('page:1:hu', 'page', 'hu', 'Szilva', facets: ['tag' => ['új']])]);

        self::assertSame(['page:1:hu'], $this->sortedIds(new SearchQuery('szilva')));
        self::assertSame([], $this->sortedIds(new SearchQuery('metszése')));
        self::assertSame([], $this->sortedIds(new SearchQuery('', filters: ['tag' => ['tél']])));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testTheLaterOfTwoDocumentsOfAnIdWins(): void
    {
        $this->engine->index([
            new SearchDocument('page:9:hu', 'page', 'hu', 'Első'),
            new SearchDocument('page:9:hu', 'page', 'hu', 'Második'),
        ]);

        self::assertSame('Második', $this->hits(new SearchQuery('második'))[0]->title);
        self::assertSame([], $this->sortedIds(new SearchQuery('első')));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testManyDocuments(): void
    {
        $documents = (static function (): iterable {
            for ($i = 0; $i < 250; ++$i) {
                yield new SearchDocument('item:' . $i . ':hu', 'item', 'hu', 'Tétel ' . $i);
            }
        })();
        $this->engine->index($documents);

        self::assertSame(250, $this->engine->search(new SearchQuery('tétel'))->total);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testDelete(): void
    {
        $this->engine->delete(['page:1:hu', 'unknown']);
        $this->engine->delete([]);

        self::assertSame(['page:1:en', 'page:2:hu', 'product:1:hu'], $this->sortedIds(new SearchQuery('')));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testClear(): void
    {
        $this->engine->clear('page', 'hu');
        self::assertSame(['page:1:en', 'product:1:hu'], $this->sortedIds(new SearchQuery('')));

        $this->engine->clear(lang: 'en');
        self::assertSame(['product:1:hu'], $this->sortedIds(new SearchQuery('')));

        $this->engine->clear();
        self::assertSame([], $this->sortedIds(new SearchQuery('')));
    }

    /**
     * @return list<SearchHit>
     */
    private function hits(SearchQuery $query): array
    {
        return $this->engine->search($query)->hits;
    }

    /**
     * @return list<string>
     */
    private function ids(SearchQuery $query): array
    {
        return array_map(static fn (SearchHit $hit): string => $hit->id, $this->hits($query));
    }

    /**
     * @return list<string>
     */
    private function sortedIds(SearchQuery $query): array
    {
        $ids = $this->ids($query);
        sort($ids);

        return $ids;
    }
}
