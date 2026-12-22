<?php

namespace Hgabka\SearchBundle\Engine\Meilisearch;

use DateInvalidTimeZoneException;
use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeZone;
use Hgabka\SearchBundle\Document\SearchDocument;
use Hgabka\SearchBundle\Engine\RebuildableEngineInterface;
use Hgabka\SearchBundle\Highlight\Highlighter;
use Hgabka\SearchBundle\Highlight\TextFolder;
use Hgabka\SearchBundle\Query\SearchHit;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Query\SearchResult;
use Hgabka\SearchBundle\Query\SearchSort;
use InvalidArgumentException;
use Meilisearch\Client;
use Meilisearch\Exceptions\ApiException;
use Meilisearch\Exceptions\ExceptionInterface;
use RuntimeException;
use Throwable;

use function array_slice;
use function count;
use function in_array;
use function sprintf;

use const DATE_ATOM;

/**
 * Search in Meilisearch, one index for every language.
 *
 * Meilisearch finds only the last word of a query by its beginning, has no "or" and no weight of a
 * document. So the beginnings of the words are stored in a field of their own, and the engine takes the
 * matches (at most $maxHits) and does the rest itself: the union of the alternatives, the boost, the
 * order, the facets and the page.
 */
final readonly class MeilisearchEngine implements RebuildableEngineInterface
{
    private const int BATCH_SIZE = 100;

    private const int MAX_FACET_VALUES = 100;

    private const int TASK_TIMEOUT_MS = 60000;

    /** the longest beginning of a word that is stored */
    private const int MAX_PREFIX_LENGTH = 30;

    /** Meilisearch reads only this many words of an attribute (65535), every beginning takes two */
    private const int MAX_PREFIXES = 30000;

    /**
     * Stands between the beginnings: Meilisearch splits a word into two that follow each other, so "te tel"
     * would be found for "tetel".
     */
    private const string PREFIX_SEPARATOR = ' qxq ';

    private const int PREFIX_CHUNK = 500;

    /** the combinations of the alternatives that are searched */
    private const int MAX_COMBINATIONS = 32;

    /** a document without a date is the last in the date order */
    private const int NO_DATE = -9_999_999_999;

    /**
     * @throws InvalidArgumentException
     */
    public function __construct(
        private Client $client,
        private Highlighter $highlighter,
        private string $index = 'hgabka_search',
        private bool $typoTolerance = true,
        private int $maxHits = 1000,
    ) {
        if (1 !== preg_match('/^[a-zA-Z0-9_-]+$/', $index)) {
            throw new InvalidArgumentException(sprintf('Invalid index name "%s": letters, digits, "-" and "_".', $index));
        }
    }

    public static function getName(): string
    {
        return 'meilisearch';
    }

    /**
     * @throws ExceptionInterface
     * @throws RuntimeException
     */
    public function index(iterable $documents): void
    {
        $exists = false;
        foreach ($this->batches($documents) as $batch) {
            if (!$exists) {
                $this->ensureIndex($this->index);
                $exists = true;
            }
            $this->wait($this->client->index($this->index)->addDocuments($batch, 'key'));
        }
    }

    /**
     * @throws ExceptionInterface
     * @throws RuntimeException
     */
    public function delete(array $ids): void
    {
        if ([] !== $ids) {
            $this->wait($this->client->index($this->index)->deleteDocuments(array_map($this->key(...), $ids)), 'index_not_found');
        }
    }

    /**
     * @throws ExceptionInterface
     * @throws RuntimeException
     */
    public function clear(?string $type = null, ?string $lang = null): void
    {
        $filter = $this->filter($lang, null === $type ? [] : [$type]);
        $index = $this->client->index($this->index);

        $this->wait([] === $filter ? $index->deleteAllDocuments() : $index->deleteDocuments(['filter' => implode(' AND ', $filter)]), 'index_not_found');
    }

    /**
     * @throws ExceptionInterface
     * @throws RuntimeException
     * @throws Throwable
     */
    public function rebuild(iterable $documents): void
    {
        $new = $this->index . '_new';
        // what a broken rebuild left there
        $this->deleteIndex($new);

        try {
            $this->ensureIndex($new);
            foreach ($this->batches($documents) as $batch) {
                $this->wait($this->client->index($new)->addDocuments($batch, 'key'));
            }
            $this->ensureIndex($this->index);
            // in one step: the searches see the old content until here
            $this->wait($this->client->swapIndexes([[$this->index, $new]]));
        } finally {
            $this->deleteIndex($new);
        }
    }

    /**
     * @throws ExceptionInterface
     * @throws DateMalformedStringException
     * @throws DateInvalidTimeZoneException
     */
    public function search(SearchQuery $query): SearchResult
    {
        $words = $query->words();
        // a term of punctuation only finds nothing (an empty term finds everything)
        if ([] === $words && '' !== $query->term) {
            return new SearchResult($query);
        }

        try {
            $candidates = $this->candidates($query);
        } catch (ApiException $e) {
            // nothing has been indexed yet
            if ('index_not_found' === $e->errorCode) {
                return new SearchResult($query);
            }

            throw $e;
        }

        $filters = array_filter($query->filters, static fn (array $values): bool => [] !== $values);
        $matching = array_values(array_filter($candidates, fn (array $candidate): bool => $this->matches($candidate, $filters)));

        $byDate = SearchSort::Date === $query->sort;
        usort($matching, static function (array $a, array $b) use ($byDate): int {
            $score = $b['score'] <=> $a['score'];
            $date = $b['timestamp'] <=> $a['timestamp'];

            return ($byDate ? ($date ?: $score) : ($score ?: $date)) ?: strcmp($a['id'], $b['id']);
        });

        $facets = [];
        foreach ($query->facets as $name) {
            $others = $filters;
            unset($others[$name]);
            $facets[$name] = $this->counts($candidates, $name, $others);
        }

        return new SearchResult($query, $this->hits(array_slice($matching, $query->offset(), $query->limit), $words), count($matching), $facets);
    }

    /**
     * The documents of the language and the types that have the words, without their texts.
     *
     * @throws ExceptionInterface
     *
     * @return array<string, array{key: string, id: string, score: float, timestamp: int, facets: array<string, list<string>>}>
     */
    private function candidates(SearchQuery $query): array
    {
        // a query for every combination of the alternatives
        $terms = [''];
        foreach ($query->wordGroups() as $group) {
            $next = [];
            foreach ($terms as $term) {
                foreach ($group as $word) {
                    $next[] = ltrim($term . ' ' . $word);
                }
            }
            $terms = array_slice($next, 0, self::MAX_COMBINATIONS);
        }

        $filter = $this->filter($query->lang, $query->types);
        $candidates = [];
        foreach ($terms as $term) {
            $response = $this->client->index($this->index)->rawSearch($term, [
                'filter' => $filter,
                'matchingStrategy' => 'all',
                'limit' => $this->maxHits,
                'attributesToRetrieve' => ['key', 'id', 'boost', 'timestamp', 'facets'],
                'showRankingScore' => true,
                // without words the newest are the ones to keep
                'sort' => '' === $term ? ['timestamp:desc'] : [],
            ]);

            foreach ($response['hits'] as $hit) {
                $score = (float) $hit['_rankingScore'] * (float) $hit['boost'];
                $key = (string) $hit['key'];
                if (!isset($candidates[$key]) || $candidates[$key]['score'] < $score) {
                    $candidates[$key] = [
                        'key' => $key,
                        'id' => (string) $hit['id'],
                        'score' => $score,
                        'timestamp' => (int) $hit['timestamp'],
                        'facets' => (array) ($hit['facets'] ?? []),
                    ];
                }
            }
        }

        return $candidates;
    }

    /**
     * @param array{facets: array<string, list<string>>} $candidate
     * @param array<string, list<string>>                $filters
     */
    private function matches(array $candidate, array $filters): bool
    {
        foreach ($filters as $name => $values) {
            if ([] === array_intersect($candidate['facets'][$name] ?? [], $values)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, array{facets: array<string, list<string>>}> $candidates
     * @param array<string, list<string>>                               $filters
     *
     * @return array<string, int> value => number of documents, the most frequent first
     */
    private function counts(array $candidates, string $name, array $filters): array
    {
        $counts = [];
        foreach ($candidates as $candidate) {
            if ($this->matches($candidate, $filters)) {
                foreach ($candidate['facets'][$name] ?? [] as $value) {
                    $counts[$value] = ($counts[$value] ?? 0) + 1;
                }
            }
        }
        uksort($counts, static fn (int|string $a, int|string $b): int => ($counts[$b] <=> $counts[$a]) ?: strcmp((string) $a, (string) $b));

        return array_slice($counts, 0, self::MAX_FACET_VALUES, true);
    }

    /**
     * @param list<array{key: string, score: float}> $page
     * @param list<string>                           $words
     *
     * @throws ExceptionInterface
     * @throws DateMalformedStringException
     * @throws DateInvalidTimeZoneException
     *
     * @return list<SearchHit>
     */
    private function hits(array $page, array $words): array
    {
        if ([] === $page) {
            return [];
        }

        $response = $this->client->index($this->index)->rawSearch('', [
            'filter' => sprintf('key IN [%s]', implode(', ', array_column($page, 'key'))),
            'limit' => count($page),
            'attributesToRetrieve' => ['key', 'id', 'type', 'lang', 'title', 'summary', 'content', 'url', 'published_at'],
        ]);
        $sources = array_column($response['hits'], null, 'key');

        $hits = [];
        foreach ($page as $candidate) {
            $source = $sources[$candidate['key']] ?? null;
            // removed since the first query
            if (null === $source) {
                continue;
            }

            $title = (string) $source['title'];
            $excerpt = $this->highlighter->excerpt((string) $source['content'], $words);
            if (null === $excerpt || !str_contains($excerpt, '<mark>')) {
                $excerpt = $this->highlighter->excerpt((string) $source['summary'], $words) ?? $excerpt;
            }

            $hits[] = new SearchHit(
                (string) $source['id'],
                (string) $source['type'],
                (string) $source['lang'],
                $title,
                isset($source['url']) ? (string) $source['url'] : null,
                isset($source['published_at'])
                    ? new DateTimeImmutable((string) $source['published_at'])->setTimezone(new DateTimeZone(date_default_timezone_get()))
                    : null,
                $candidate['score'],
                $this->highlighter->highlight($title, $words),
                $excerpt,
            );
        }

        return $hits;
    }

    /**
     * @param list<string> $types
     *
     * @return list<string> the conditions, all of them have to be true
     */
    private function filter(?string $lang, array $types): array
    {
        $quote = static fn (string $value): string => "'" . addcslashes($value, "'\\") . "'";

        $filter = [];
        if (null !== $lang) {
            $filter[] = 'lang = ' . $quote($lang);
        }
        if ([] !== $types) {
            $filter[] = sprintf('type IN [%s]', implode(', ', array_map($quote, $types)));
        }

        return $filter;
    }

    /**
     * The ids have characters Meilisearch does not take as a primary key.
     */
    private function key(string $id): string
    {
        return hash('xxh128', $id);
    }

    /**
     * @param iterable<SearchDocument> $documents
     *
     * @return iterable<list<array<string, mixed>>>
     */
    private function batches(iterable $documents): iterable
    {
        $batch = [];
        foreach ($documents as $document) {
            // the later one of two documents of an id wins
            $batch[$document->id] = [
                'key' => $this->key($document->id),
                'id' => $document->id,
                'type' => $document->type,
                'lang' => $document->lang,
                'title' => $document->title,
                'summary' => $document->summary,
                'content' => $document->content,
                'prefixes' => $this->prefixes($document),
                'url' => $document->url,
                'published_at' => $document->date?->format(DATE_ATOM),
                'timestamp' => $document->date?->getTimestamp() ?? self::NO_DATE,
                'boost' => $document->boost,
                'facets' => (object) $document->facets,
            ];
            if (count($batch) >= self::BATCH_SIZE) {
                yield array_values($batch);
                $batch = [];
            }
        }
        if ([] !== $batch) {
            yield array_values($batch);
        }
    }

    /**
     * The beginnings of the words, so that every word of a query can be one.
     *
     * @return list<string>
     */
    private function prefixes(SearchDocument $document): array
    {
        $prefixes = [];
        foreach (array_unique(TextFolder::words($document->title . ' ' . $document->summary . ' ' . $document->content)) as $word) {
            $word = mb_strtolower($word);
            $length = min(mb_strlen($word) - 1, self::MAX_PREFIX_LENGTH);
            for ($i = 1; $i <= $length; ++$i) {
                $prefixes[mb_substr($word, 0, $i)] = true;
            }
            if (count($prefixes) >= self::MAX_PREFIXES) {
                break;
            }
        }
        // numbers would become integer keys
        $prefixes = array_map(strval(...), array_keys($prefixes));

        return array_map(static fn (array $chunk): string => implode(self::PREFIX_SEPARATOR, $chunk) . self::PREFIX_SEPARATOR, array_chunk($prefixes, self::PREFIX_CHUNK));
    }

    /**
     * Creates the index with its settings; one that is there is left alone.
     *
     * @throws ExceptionInterface
     * @throws RuntimeException
     */
    private function ensureIndex(string $index): void
    {
        try {
            $this->client->getRawIndex($index);

            return;
        } catch (ApiException $e) {
            if ('index_not_found' !== $e->errorCode) {
                throw $e;
            }
        }

        $this->wait($this->client->createIndex($index, ['primaryKey' => 'key']), 'index_already_exists');
        $this->wait($this->client->index($index)->updateSettings([
            'searchableAttributes' => ['title', 'summary', 'content', 'prefixes'],
            'filterableAttributes' => ['key', 'type', 'lang'],
            'sortableAttributes' => ['timestamp'],
            'typoTolerance' => ['enabled' => $this->typoTolerance, 'disableOnAttributes' => ['prefixes']],
            'pagination' => ['maxTotalHits' => $this->maxHits],
        ]));
    }

    /**
     * @throws ExceptionInterface
     * @throws RuntimeException
     */
    private function deleteIndex(string $index): void
    {
        $this->wait($this->client->deleteIndex($index), 'index_not_found');
    }

    /**
     * The writes of Meilisearch are tasks: waited for, so they are visible and their errors are seen.
     *
     * @param array<array-key, mixed> $task
     *
     * @throws ExceptionInterface
     * @throws RuntimeException
     */
    private function wait(array $task, string ...$ignored): void
    {
        $done = $this->client->waitForTask($task['taskUid'], self::TASK_TIMEOUT_MS);
        if ('succeeded' !== $done['status'] && !in_array($done['error']['code'] ?? '', $ignored, true)) {
            throw new RuntimeException(sprintf('Meilisearch: %s', $done['error']['message'] ?? $done['status']));
        }
    }
}
