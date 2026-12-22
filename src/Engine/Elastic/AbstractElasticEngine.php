<?php

namespace Hgabka\SearchBundle\Engine\Elastic;

use DateInvalidTimeZoneException;
use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeZone;
use Hgabka\SearchBundle\Document\SearchDocument;
use Hgabka\SearchBundle\Engine\RebuildableEngineInterface;
use Hgabka\SearchBundle\Highlight\Highlighter;
use Hgabka\SearchBundle\Query\SearchHit;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Query\SearchResult;
use Hgabka\SearchBundle\Query\SearchSort;
use InvalidArgumentException;
use Random\RandomException;
use RuntimeException;
use stdClass;
use Throwable;

use function count;
use function sprintf;

/**
 * What the engines with the query language of Elasticsearch share. An index per language, its name is
 * "<prefix>_<lang>-<generation>"; the alias "<prefix>_<lang>" is the one of the language, the alias
 * "<prefix>" has every index. A rebuild fills new indexes and moves the aliases in one step.
 */
abstract class AbstractElasticEngine implements RebuildableEngineInterface
{
    private const int BATCH_SIZE = 100;

    private const int MAX_FACET_VALUES = 100;

    private const int EXCERPT_LENGTH = 200;

    /** The token filters that stem the languages; the others are not stemmed */
    private const array STEMMERS = [
        'hu' => ['hg_hungarian' => ['type' => 'stemmer', 'language' => 'light_hungarian']],
        'en' => [
            'hg_english_possessive' => ['type' => 'stemmer', 'language' => 'possessive_english'],
            'hg_english' => ['type' => 'stemmer', 'language' => 'english'],
        ],
    ];

    /** field => weight of a stemmed hit and of a prefix hit */
    private const array FIELDS = ['title' => [6, 3], 'summary' => [4, 2], 'content' => [2, 1]];

    /**
     * @throws InvalidArgumentException
     */
    public function __construct(private readonly Highlighter $highlighter, private readonly string $prefix = 'hgabka_search')
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_]*$/', $prefix)) {
            throw new InvalidArgumentException(sprintf('Invalid index prefix "%s": lowercase letters, digits and "_".', $prefix));
        }
    }

    /**
     * @throws RuntimeException
     */
    public function index(iterable $documents): void
    {
        $indexes = [];
        $written = false;
        foreach ($this->batches($documents) as $batch) {
            foreach ($batch as $document) {
                $indexes[$document->lang] ??= $this->ensureIndex($document->lang);
            }
            $this->write($batch, $indexes, true);
            $written = true;
        }

        // visible to the searches from here
        if ($written) {
            $this->refresh($this->prefix);
        }
    }

    public function delete(array $ids): void
    {
        if ([] !== $ids) {
            $this->deleteByQuery($this->prefix, ['ids' => ['values' => $ids]]);
        }
    }

    public function clear(?string $type = null, ?string $lang = null): void
    {
        $this->deleteByQuery(
            null === $lang ? $this->prefix : $this->alias($lang),
            null === $type ? ['match_all' => new stdClass()] : ['term' => ['type' => $type]],
        );
    }

    /**
     * @throws RuntimeException
     * @throws RandomException
     * @throws Throwable
     */
    public function rebuild(iterable $documents): void
    {
        $generation = bin2hex(random_bytes(4));
        /** @var array<string, string> $indexes language => the new index */
        $indexes = [];

        try {
            foreach ($this->batches($documents) as $batch) {
                foreach ($batch as $document) {
                    if (!isset($indexes[$document->lang])) {
                        $index = $this->alias($document->lang) . '-' . $generation;
                        $this->createIndex($index, $this->definition($document->lang));
                        $indexes[$document->lang] = $index;
                    }
                }
                $this->write($batch, $indexes, false);
            }

            $actions = [];
            foreach ($indexes as $lang => $index) {
                $this->refresh($index);
                $actions[] = ['add' => ['index' => $index, 'alias' => $this->prefix]];
                $actions[] = ['add' => ['index' => $index, 'alias' => $this->alias($lang), 'is_write_index' => true]];
            }
            foreach ($this->aliasedIndexes($this->prefix) as $old) {
                $actions[] = ['remove_index' => ['index' => $old]];
            }
            if ([] !== $actions) {
                $this->updateAliases($actions);
            }
        } catch (Throwable $e) {
            foreach ($indexes as $index) {
                $this->deleteIndex($index);
            }

            throw $e;
        }
    }

    /**
     * @throws DateInvalidTimeZoneException
     * @throws DateMalformedStringException
     */
    public function search(SearchQuery $query): SearchResult
    {
        $words = $query->words();
        // a term of punctuation only finds nothing (an empty term finds everything)
        if ([] === $words && '' !== $query->term) {
            return new SearchResult($query);
        }

        $response = $this->request(null === $query->lang ? $this->prefix : $this->alias($query->lang), $this->body($query, $words));

        $facets = [];
        foreach ($query->facets as $name) {
            $facets[$name] = [];
            foreach ($response['aggregations']['facet_' . $name]['values']['buckets'] ?? [] as $bucket) {
                $facets[$name][(string) $bucket['key']] = (int) $bucket['doc_count'];
            }
        }

        $hits = [];
        foreach ($response['hits']['hits'] ?? [] as $hit) {
            $hits[] = $this->hit($hit, $words);
        }

        return new SearchResult($query, $hits, (int) ($response['hits']['total']['value'] ?? 0), $facets);
    }

    /**
     * Creates the index; one that is there is not an error.
     *
     * @param array<string, mixed> $definition
     */
    abstract protected function createIndex(string $index, array $definition): void;

    abstract protected function deleteIndex(string $index): void;

    abstract protected function aliasExists(string $alias): bool;

    /**
     * @return list<string> the indexes of the alias, none when it does not exist
     */
    abstract protected function aliasedIndexes(string $alias): array;

    /**
     * @param list<array<string, array<string, mixed>>> $actions applied in one step
     */
    abstract protected function updateAliases(array $actions): void;

    /**
     * Writes into aliases or indexes that exist, none is created by it.
     *
     * @param list<array<string, mixed>> $lines the action and source lines of the bulk API
     *
     * @return array<string, mixed>
     */
    abstract protected function bulk(array $lines, bool $requireAlias): array;

    /**
     * Makes what was written visible to the searches.
     */
    abstract protected function refresh(string $index): void;

    /**
     * Removes and refreshes; a missing index is not an error.
     *
     * @param array<string, mixed> $query
     */
    abstract protected function deleteByQuery(string $index, array $query): void;

    /**
     * A search; a missing index has no hits.
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    abstract protected function request(string $index, array $body): array;

    private function alias(string $lang): string
    {
        return $this->prefix . '_' . str_replace('-', '_', strtolower($lang));
    }

    /**
     * @return string the alias of the language, with an index behind it
     */
    private function ensureIndex(string $lang): string
    {
        $alias = $this->alias($lang);
        if (!$this->aliasExists($alias)) {
            // the same name for concurrent writers: only one of them creates it
            $this->createIndex($alias . '-1', $this->definition($lang) + ['aliases' => [$this->prefix => new stdClass(), $alias => ['is_write_index' => true]]]);
        }

        return $alias;
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(string $lang): array
    {
        $stemmers = self::STEMMERS[substr($lang, 0, strcspn($lang, '_-'))] ?? [];
        $analyzer = static fn (array $filters): array => ['type' => 'custom', 'tokenizer' => 'standard', 'filter' => ['lowercase', ...$filters, 'asciifolding']];
        $text = ['type' => 'text', 'analyzer' => 'hg_text', 'fields' => ['prefix' => ['type' => 'text', 'analyzer' => 'hg_prefix']]];
        $analysis = ['analyzer' => ['hg_text' => $analyzer(array_keys($stemmers)), 'hg_prefix' => $analyzer([])]];
        if ([] !== $stemmers) {
            $analysis['filter'] = $stemmers;
        }

        return [
            'settings' => ['auto_expand_replicas' => '0-1', 'analysis' => $analysis],
            'mappings' => [
                'dynamic' => false,
                'dynamic_templates' => [['facets' => ['path_match' => 'facets.*', 'mapping' => ['type' => 'keyword']]]],
                'properties' => [
                    'id' => ['type' => 'keyword'],
                    'type' => ['type' => 'keyword'],
                    'lang' => ['type' => 'keyword'],
                    'url' => ['type' => 'keyword', 'index' => false, 'doc_values' => false],
                    'published_at' => ['type' => 'date'],
                    'boost' => ['type' => 'float'],
                    'title' => $text,
                    'summary' => $text,
                    'content' => $text,
                    'facets' => ['type' => 'object', 'dynamic' => true],
                ],
            ],
        ];
    }

    /**
     * @param iterable<SearchDocument> $documents
     *
     * @return iterable<array<string, SearchDocument>> by id: the later one of two documents of an id wins
     */
    private function batches(iterable $documents): iterable
    {
        $batch = [];
        foreach ($documents as $document) {
            $batch[$document->id] = $document;
            if (count($batch) >= self::BATCH_SIZE) {
                yield $batch;
                $batch = [];
            }
        }
        if ([] !== $batch) {
            yield $batch;
        }
    }

    /**
     * @param array<string, SearchDocument> $documents
     * @param array<string, string>         $indexes   language => alias or index
     *
     * @throws RuntimeException
     */
    private function write(array $documents, array $indexes, bool $requireAlias): void
    {
        $lines = [];
        foreach ($documents as $document) {
            $lines[] = ['index' => ['_index' => $indexes[$document->lang], '_id' => $document->id]];
            $lines[] = [
                'id' => $document->id,
                'type' => $document->type,
                'lang' => $document->lang,
                'title' => $document->title,
                'summary' => $document->summary,
                'content' => $document->content,
                'url' => $document->url,
                'published_at' => $document->date?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
                'boost' => $document->boost,
                'facets' => [] === $document->facets ? new stdClass() : $document->facets,
            ];
        }

        $response = $this->bulk($lines, $requireAlias);
        if ($response['errors'] ?? false) {
            foreach ($response['items'] ?? [] as $item) {
                if (isset($item['index']['error'])) {
                    throw new RuntimeException(sprintf('The document "%s" was not indexed: %s', $item['index']['_id'] ?? '', $item['index']['error']['reason'] ?? 'unknown error'));
                }
            }
        }
    }

    /**
     * @param list<string> $words
     *
     * @return array<string, mixed>
     */
    private function body(SearchQuery $query, array $words): array
    {
        $must = [];
        foreach ($query->wordGroups() as $group) {
            $should = [];
            foreach ($group as $word) {
                foreach (self::FIELDS as $field => [$stemmed, $prefix]) {
                    $should[] = ['match' => [$field => ['query' => $word, 'boost' => $stemmed]]];
                    $should[] = ['match_bool_prefix' => [$field . '.prefix' => ['query' => $word, 'boost' => $prefix]]];
                }
            }
            $must[] = ['bool' => ['should' => $should, 'minimum_should_match' => 1]];
        }
        $types = [] === $query->types ? [] : [['terms' => ['type' => $query->types]]];

        $date = ['published_at' => ['order' => 'desc', 'missing' => '_last']];
        $score = ['_score' => ['order' => 'desc']];

        $body = [
            'from' => $query->offset(),
            'size' => $query->limit,
            'track_total_hits' => true,
            'track_scores' => true,
            'query' => ['function_score' => [
                'query' => ['bool' => ['must' => [] === $must ? ['match_all' => new stdClass()] : $must, 'filter' => $types]],
                'field_value_factor' => ['field' => 'boost', 'missing' => 1],
                // without words the score is the boost alone
                'boost_mode' => [] === $must ? 'replace' : 'multiply',
            ]],
            'sort' => [...(SearchSort::Date === $query->sort ? [$date, $score] : [$score, $date]), ['id' => ['order' => 'asc']]],
        ];

        $filters = [];
        foreach ($query->filters as $name => $values) {
            if ([] !== $values) {
                // no document has a facet with such a name
                $filters[$name] = $this->isName($name) ? ['terms' => ['facets.' . $name => $values]] : ['match_none' => new stdClass()];
            }
        }
        // after the query: the counts of a facet leave its own filter out
        if ([] !== $filters) {
            $body['post_filter'] = ['bool' => ['filter' => array_values($filters)]];
        }
        foreach ($query->facets as $name) {
            if (!$this->isName($name)) {
                continue;
            }
            $others = $filters;
            unset($others[$name]);
            $body['aggs']['facet_' . $name] = [
                'filter' => ['bool' => ['filter' => array_values($others)]],
                'aggs' => ['values' => ['terms' => ['field' => 'facets.' . $name, 'size' => self::MAX_FACET_VALUES, 'order' => [['_count' => 'desc'], ['_key' => 'asc']]]]],
            ];
        }

        if ([] !== $words) {
            $body['highlight'] = [
                // the encoder makes the snippets safe HTML
                'encoder' => 'html',
                'pre_tags' => ['<mark>'],
                'post_tags' => ['</mark>'],
                // the words found by prefix are marked in the field itself
                'require_field_match' => false,
                'fields' => [
                    'title' => ['number_of_fragments' => 0],
                    'summary' => ['number_of_fragments' => 1, 'fragment_size' => self::EXCERPT_LENGTH],
                    'content' => ['number_of_fragments' => 1, 'fragment_size' => self::EXCERPT_LENGTH],
                ],
            ];
        }

        return $body;
    }

    /**
     * @param array<string, mixed> $hit
     * @param list<string>         $words
     *
     * @throws DateInvalidTimeZoneException
     * @throws DateMalformedStringException
     */
    private function hit(array $hit, array $words): SearchHit
    {
        $source = $hit['_source'];
        $title = (string) $source['title'];
        $snippets = $hit['highlight'] ?? [];

        // what the server did not mark is marked (or only cut) here
        $excerpt = $snippets['content'][0] ?? $snippets['summary'][0] ?? null;
        if (null === $excerpt) {
            $excerpt = $this->highlighter->excerpt((string) ($source['content'] ?? ''), $words);
            if (null === $excerpt || !str_contains($excerpt, '<mark>')) {
                $excerpt = $this->highlighter->excerpt((string) ($source['summary'] ?? ''), $words) ?? $excerpt;
            }
        }

        $date = isset($source['published_at'])
            ? new DateTimeImmutable((string) $source['published_at'])->setTimezone(new DateTimeZone(date_default_timezone_get()))
            : null;

        return new SearchHit(
            (string) $source['id'],
            (string) $source['type'],
            (string) $source['lang'],
            $title,
            isset($source['url']) ? (string) $source['url'] : null,
            $date,
            (float) ($hit['_score'] ?? 0),
            $snippets['title'][0] ?? $this->highlighter->highlight($title, $words),
            $excerpt,
        );
    }

    /**
     * The names end up in field names: what is not a name of a facet matches nothing.
     */
    private function isName(string $name): bool
    {
        return 1 === preg_match(SearchDocument::NAME_PATTERN, $name);
    }
}
