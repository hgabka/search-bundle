<?php

namespace Hgabka\SearchBundle\Engine\Database;

use DateInvalidTimeZoneException;
use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;
use Hgabka\SearchBundle\Document\SearchDocument;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Highlight\Highlighter;
use Hgabka\SearchBundle\Highlight\TextFolder;
use Hgabka\SearchBundle\Query\SearchHit;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Query\SearchResult;
use Hgabka\SearchBundle\Query\SearchSort;

use function array_slice;
use function count;
use function in_array;
use function sprintf;

/**
 * Search in MySQL or MariaDB, without a search server. Every word of the term has to be found as the
 * beginning of a word; there is no stemming.
 *
 * Long enough words are found by the FULLTEXT index, the short ones and the stopwords (the index leaves
 * them out) by LIKE, anywhere in the text. InnoDB finds only committed rows by the index.
 */
final readonly class DatabaseEngine implements SearchEngineInterface
{
    private const int MAX_WORDS = 10;

    private const int BATCH_SIZE = 100;

    private const int MAX_FACET_VALUES = 100;

    /** The default stopwords of InnoDB */
    private const array STOPWORDS = ['a', 'about', 'an', 'are', 'as', 'at', 'be', 'by', 'com', 'de', 'en', 'for', 'from', 'how', 'i', 'in', 'is', 'it', 'la', 'of', 'on', 'or', 'that', 'the', 'this', 'to', 'was', 'what', 'when', 'where', 'who', 'will', 'with', 'und', 'www'];

    public function __construct(private readonly Connection $connection, private readonly Highlighter $highlighter)
    {
    }

    public static function getName(): string
    {
        return 'database';
    }

    /**
     * @throws DBALException
     */
    public function index(iterable $documents): void
    {
        $batch = [];
        foreach ($documents as $document) {
            // the later one of two documents of the same id wins
            $batch[$document->id] = $document;
            if (count($batch) >= self::BATCH_SIZE) {
                $this->write($batch);
                $batch = [];
            }
        }
        if ([] !== $batch) {
            $this->write($batch);
        }
    }

    /**
     * @throws DBALException
     */
    public function delete(array $ids): void
    {
        foreach (array_chunk($ids, self::BATCH_SIZE) as $chunk) {
            // the facets go with the foreign key
            $this->connection->executeStatement('DELETE FROM ' . DatabaseSchema::DOCUMENT_TABLE . ' WHERE id IN (?)', [$chunk], [ArrayParameterType::STRING]);
        }
    }

    /**
     * @throws DBALException
     */
    public function clear(?string $type = null, ?string $lang = null): void
    {
        $where = [];
        $params = [];
        if (null !== $type) {
            $where[] = 'type = ?';
            $params[] = $type;
        }
        if (null !== $lang) {
            $where[] = 'lang = ?';
            $params[] = $lang;
        }

        $this->connection->executeStatement('DELETE FROM ' . DatabaseSchema::DOCUMENT_TABLE . ([] === $where ? '' : ' WHERE ' . implode(' AND ', $where)), $params);
    }

    /**
     * @throws DBALException
     * @throws DateInvalidTimeZoneException
     * @throws DateMalformedStringException
     */
    public function search(SearchQuery $query): SearchResult
    {
        $words = array_slice(array_values(array_unique(array_map(mb_strtolower(...), TextFolder::words($query->term)))), 0, self::MAX_WORDS);
        // a term of punctuation only finds nothing (an empty term finds everything)
        if ([] === $words && '' !== $query->term) {
            return new SearchResult($query);
        }

        $minTokenSize = $this->minTokenSize();

        $facets = [];
        foreach ($query->facets as $facet) {
            $facets[$facet] = $this->countFacet($query, $words, $facet, $minTokenSize);
        }

        $filter = $this->filter($query, $words, $minTokenSize);
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . DatabaseSchema::DOCUMENT_TABLE . ' d' . $filter->where(), $filter->params, $filter->types);
        if ($total <= $query->offset()) {
            return new SearchResult($query, total: $total, facets: $facets);
        }

        [$score, $scoreParams] = $this->score($words);
        $date = 'd.published_at IS NULL, d.published_at DESC';
        $order = SearchSort::Date === $query->sort ? $date . ', score DESC' : 'score DESC, ' . $date;

        $rows = $this->connection->fetchAllAssociative(
            sprintf('SELECT d.id, d.type, d.lang, d.title, d.summary, d.content, d.url, d.published_at, %s AS score FROM %s d%s ORDER BY %s, d.id LIMIT %d OFFSET %d', $score, DatabaseSchema::DOCUMENT_TABLE, $filter->where(), $order, $query->limit, $query->offset()),
            [...$scoreParams, ...$filter->params],
            // the parameters of the score are strings (the default type)
            $filter->typesAfter(count($scoreParams)),
        );

        return new SearchResult($query, array_map(fn (array $row): SearchHit => $this->hit($row, $words), $rows), $total, $facets);
    }

    /**
     * @param array<string, SearchDocument> $documents
     *
     * @throws DBALException
     */
    private function write(array $documents): void
    {
        $this->connection->transactional(function () use ($documents): void {
            $this->delete(array_values(array_map(static fn (SearchDocument $document): string => $document->id, $documents)));

            foreach ($documents as $document) {
                $this->connection->insert(DatabaseSchema::DOCUMENT_TABLE, [
                    'id' => $document->id,
                    'type' => $document->type,
                    'lang' => $document->lang,
                    'title' => $document->title,
                    'summary' => $document->summary,
                    'content' => $document->content,
                    'url' => $document->url,
                    // stored in UTC
                    'published_at' => $document->date?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                    'boost' => $document->boost,
                ]);

                foreach ($document->facets as $name => $values) {
                    foreach ($values as $value) {
                        $this->connection->insert(DatabaseSchema::FACET_TABLE, ['document_id' => $document->id, 'name' => $name, 'value' => $value]);
                    }
                }
            }
        });
    }

    /**
     * The conditions of a query.
     *
     * @param list<string> $words
     * @param null|string  $withoutFacet the filter of this facet is left out (to count its values)
     */
    private function filter(SearchQuery $query, array $words, int $minTokenSize, ?string $withoutFacet = null): SqlFilter
    {
        $filter = new SqlFilter();

        if (null !== $query->lang) {
            $filter->add('d.lang = ?', $query->lang);
        }
        if ([] !== $query->types) {
            $filter->addList('d.type IN (?)', $query->types);
        }
        foreach ($query->filters as $name => $values) {
            if ($name === $withoutFacet || [] === $values) {
                continue;
            }
            $filter->add('EXISTS (SELECT 1 FROM ' . DatabaseSchema::FACET_TABLE . ' f WHERE f.document_id = d.id AND f.name = ?', (string) $name);
            $filter->appendList(' AND f.value IN (?))', $values);
        }

        foreach ($words as $word) {
            if (mb_strlen($word) >= $minTokenSize && !in_array($word, self::STOPWORDS, true)) {
                // a word has no operator of the boolean mode in it
                $filter->add('MATCH(d.title, d.summary, d.content) AGAINST (? IN BOOLEAN MODE)', '+' . $word . '*');
            } else {
                $like = $this->like($word);
                $filter->add('(d.title LIKE ? OR d.summary LIKE ? OR d.content LIKE ?)', $like, $like, $like);
            }
        }

        return $filter;
    }

    /**
     * Where the words are counts more than the relevance of the index: that is 0 for a word of every document.
     *
     * @param list<string> $words
     *
     * @return array{string, list<string>}
     */
    private function score(array $words): array
    {
        if ([] === $words) {
            return ['d.boost', []];
        }

        $parts = [];
        $params = [];
        foreach ($words as $word) {
            $parts[] = '3 * (d.title LIKE ?) + 2 * (d.summary LIKE ?) + (d.content LIKE ?)';
            array_push($params, $this->like($word), $this->like($word), $this->like($word));
        }
        $parts[] = 'MATCH(d.title, d.summary, d.content) AGAINST (? IN BOOLEAN MODE)';
        $params[] = implode(' ', array_map(static fn (string $word): string => $word . '*', $words));

        return ['d.boost * (' . implode(' + ', $parts) . ')', $params];
    }

    /**
     * @param list<string> $words
     *
     * @throws DBALException
     *
     * @return array<string, int>
     */
    private function countFacet(SearchQuery $query, array $words, string $facet, int $minTokenSize): array
    {
        $filter = $this->filter($query, $words, $minTokenSize, $facet);
        $filter->add('c.name = ?', $facet);

        $rows = $this->connection->fetchAllKeyValue(
            sprintf('SELECT c.value, COUNT(*) AS hits FROM %s c INNER JOIN %s d ON d.id = c.document_id%s GROUP BY c.value ORDER BY hits DESC, c.value LIMIT %d', DatabaseSchema::FACET_TABLE, DatabaseSchema::DOCUMENT_TABLE, $filter->where(), self::MAX_FACET_VALUES),
            $filter->params,
            $filter->types,
        );

        return array_map(intval(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string>         $words
     *
     * @throws DateInvalidTimeZoneException
     * @throws DateMalformedStringException
     */
    private function hit(array $row, array $words): SearchHit
    {
        $summary = (string) $row['summary'];
        $content = (string) $row['content'];
        // the excerpt of the text that has a found word, the content first
        $excerpt = $this->highlighter->excerpt($content, $words);
        if (null === $excerpt || !str_contains($excerpt, '<mark>')) {
            $excerpt = $this->highlighter->excerpt($summary, $words) ?? $excerpt;
        }

        $date = null;
        if (null !== $row['published_at']) {
            $date = new DateTimeImmutable((string) $row['published_at'], new DateTimeZone('UTC'))->setTimezone(new DateTimeZone(date_default_timezone_get()));
        }

        return new SearchHit(
            (string) $row['id'],
            (string) $row['type'],
            (string) $row['lang'],
            (string) $row['title'],
            null === $row['url'] ? null : (string) $row['url'],
            $date,
            (float) $row['score'],
            $this->highlighter->highlight((string) $row['title'], $words),
            $excerpt,
        );
    }

    private function like(string $word): string
    {
        return '%' . addcslashes($word, '%_\\') . '%';
    }

    /**
     * @throws DBALException
     */
    private function minTokenSize(): int
    {
        return (int) $this->connection->fetchOne('SELECT @@innodb_ft_min_token_size');
    }
}
