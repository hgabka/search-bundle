<?php

namespace Hgabka\SearchBundle\Engine\Solr;

use DateInvalidTimeZoneException;
use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeZone;
use Hgabka\SearchBundle\Document\SearchDocument;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Highlight\Highlighter;
use Hgabka\SearchBundle\Query\SearchHit;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Query\SearchResult;
use Hgabka\SearchBundle\Query\SearchSort;
use Solarium\Client;
use Solarium\Component\Result\Facet\Field as FacetResult;
use Solarium\Exception\ExceptionInterface;
use Solarium\Exception\OutOfBoundsException;
use Solarium\QueryType\Select\Query\Query as SelectQuery;
use Solarium\QueryType\Update\Query\Query as UpdateQuery;

use function count;
use function in_array;
use function is_string;

/**
 * Search in one core of Solr 9, with the configset of the bundle. The words of a term are found stemmed
 * (Hungarian, English) and as the beginnings of words; every word has to be found.
 */
final readonly class SolrEngine implements SearchEngineInterface
{
    private const int BATCH_SIZE = 100;

    private const int MAX_FACET_VALUES = 100;

    /** The languages with their own analyzer in the schema; the others use "general" */
    private const array ANALYZED_LANGUAGES = ['hu', 'en'];

    private const string OTHER_LANGUAGES = 'general';

    /** field => weight of a stemmed hit and of a prefix hit */
    private const array FIELDS = ['title' => [6, 3], 'summary' => [4, 2], 'content' => [2, 1]];

    private const int EXCERPT_LENGTH = 200;

    public function __construct(private Client $client, private Highlighter $highlighter)
    {
    }

    public static function getName(): string
    {
        return 'solr';
    }

    /**
     * @throws ExceptionInterface
     */
    public function index(iterable $documents): void
    {
        $batch = [];
        $written = false;
        foreach ($documents as $document) {
            // the later one of two documents of the same id wins
            $batch[$document->id] = $document;
            if (count($batch) >= self::BATCH_SIZE) {
                $this->add($batch);
                $batch = [];
                $written = true;
            }
        }
        if ([] !== $batch) {
            $this->add($batch);
            $written = true;
        }

        // visible to the searches from here
        if ($written) {
            $this->commit($this->client->createUpdate());
        }
    }

    /**
     * @throws ExceptionInterface
     */
    public function delete(array $ids): void
    {
        if ([] === $ids) {
            return;
        }

        $update = $this->client->createUpdate();
        $update->addDeleteByIds($ids);
        $this->commit($update);
    }

    /**
     * @throws ExceptionInterface
     */
    public function clear(?string $type = null, ?string $lang = null): void
    {
        $update = $this->client->createUpdate();
        $helper = $update->getHelper();
        $conditions = [];
        if (null !== $type) {
            $conditions[] = 'type:' . $helper->escapePhrase($type);
        }
        if (null !== $lang) {
            $conditions[] = 'lang:' . $helper->escapePhrase($lang);
        }

        $update->addDeleteQuery([] === $conditions ? '*:*' : implode(' AND ', $conditions));
        $this->commit($update);
    }

    /**
     * @throws ExceptionInterface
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

        $languages = null === $query->lang ? [...self::ANALYZED_LANGUAGES, self::OTHER_LANGUAGES] : [$this->suffix($query->lang)];

        $select = $this->client->createSelect();
        $select->setQuery('{!boost b=field(boost) v=$qq}');
        $select->addParam('qq', $this->queryString($query->wordGroups(), $languages));
        $select->setFields(['*', 'score']);
        $select->setStart($query->offset())->setRows($query->limit);

        $date = ['published_at' => SelectQuery::SORT_DESC];
        $score = ['score' => SelectQuery::SORT_DESC];
        $select->setSorts((SearchSort::Date === $query->sort ? $date + $score : $score + $date) + ['id' => SelectQuery::SORT_ASC]);

        $this->filter($select, $query);
        $this->facets($select, $query);
        if ([] !== $words) {
            $this->highlighting($select, $languages);
        }

        $result = $this->client->select($select);

        $facets = [];
        foreach ($query->facets as $name) {
            $facets[$name] = [];
            $values = $this->isName($name) ? $result->getFacetSet()?->getFacet($name) : null;
            foreach ($values instanceof FacetResult ? $values->getValues() : [] as $value => $hits) {
                $facets[$name][(string) $value] = (int) $hits;
            }
        }

        $highlighting = [] === $words ? null : $result->getHighlighting();
        $hits = [];
        foreach ($result->getDocuments() as $document) {
            $fields = $document->getFields();
            $snippets = $highlighting?->getResult($fields['id'])?->getFields() ?? [];
            $hits[] = $this->hit($fields, $snippets, $words);
        }

        return new SearchResult($query, $hits, (int) $result->getNumFound(), $facets);
    }

    /**
     * @param array<string, SearchDocument> $documents
     *
     * @throws ExceptionInterface
     */
    private function add(array $documents): void
    {
        $update = $this->client->createUpdate();
        $helper = $update->getHelper();
        $solrDocuments = [];
        foreach ($documents as $document) {
            $suffix = $this->suffix($document->lang);
            $fields = [
                'id' => $document->id,
                'type' => $document->type,
                'lang' => $document->lang,
                'title_' . $suffix => $document->title,
                'summary_' . $suffix => $document->summary,
                'content_' . $suffix => $document->content,
                'boost' => $document->boost,
            ];
            if (null !== $document->url) {
                $fields['url'] = $document->url;
            }
            if (null !== $document->date) {
                $fields['published_at'] = $helper->formatDate($document->date->setTimezone(new DateTimeZone('UTC')));
            }
            foreach ($document->facets as $name => $values) {
                $fields['facet_' . $name] = $values;
            }
            $solrDocuments[] = $update->createDocument($fields);
        }

        $update->addDocuments($solrDocuments);
        $this->client->update($update);
    }

    /**
     * @throws ExceptionInterface
     */
    private function commit(UpdateQuery $update): void
    {
        $update->addCommit();
        $this->client->update($update);
    }

    /**
     * The words need no escaping: they are lowercase letters, digits and "_" only (SearchQuery::words()),
     * so no operator of the parser. Quoting them (as the helper of the client does with "or", "and", "to")
     * would break the prefix.
     *
     * @param list<list<string>> $groups    SearchQuery::wordGroups()
     * @param list<string>       $languages
     */
    private function queryString(array $groups, array $languages): string
    {
        $required = [];
        foreach ($groups as $group) {
            $anyOf = [];
            foreach ($group as $word) {
                foreach (self::FIELDS as $field => [$stemmed, $prefix]) {
                    foreach ($languages as $language) {
                        $anyOf[] = $field . '_' . $language . ':' . $word . '^' . $stemmed;
                    }
                    $anyOf[] = $field . '_prefix:' . $word . '*^' . $prefix;
                }
            }
            $required[] = '+(' . implode(' OR ', $anyOf) . ')';
        }

        return [] === $required ? '*:*' : implode(' ', $required);
    }

    private function filter(SelectQuery $select, SearchQuery $query): void
    {
        $helper = $select->getHelper();
        $any = static fn (string $field, array $values): string => $field . ':(' . implode(' OR ', array_map($helper->escapePhrase(...), $values)) . ')';

        if (null !== $query->lang) {
            $select->createFilterQuery('lang')->setQuery($any('lang', [$query->lang]));
        }
        if ([] !== $query->types) {
            $select->createFilterQuery('type')->setQuery($any('type', $query->types));
        }

        foreach ($query->filters as $name => $values) {
            if ([] === $values) {
                continue;
            }
            // no document has a facet with such a name
            if (!$this->isName($name)) {
                $select->createFilterQuery('nothing')->setQuery('-*:*');

                continue;
            }
            // tagged: the counts of the facet leave it out
            $filter = $select->createFilterQuery('facet_' . $name)->setQuery($any('facet_' . $name, $values));
            $filter->addTag('facet_' . $name);
        }
    }

    /**
     * @throws OutOfBoundsException
     */
    private function facets(SelectQuery $select, SearchQuery $query): void
    {
        foreach ($query->facets as $name) {
            if (!$this->isName($name)) {
                continue;
            }
            $facet = $select->getFacetSet()->createFacetField($name)
                ->setField('facet_' . $name)
                ->setMinCount(1)
                ->setLimit(self::MAX_FACET_VALUES)
                ->setSort('count')
            ;
            $facet->getLocalParameters()->addExcludes(['facet_' . $name]);
        }
    }

    /**
     * @param list<string> $languages
     */
    private function highlighting(SelectQuery $select, array $languages): void
    {
        $fields = [];
        foreach ($languages as $language) {
            foreach (array_keys(self::FIELDS) as $field) {
                $fields[] = $field . '_' . $language;
            }
            // the whole title
            $select->addParam('f.title_' . $language . '.hl.fragsize', 0);
        }

        $select->getHighlighting()->setFields(implode(',', $fields));
        // the encoder makes the snippets safe HTML
        $select->addParam('hl.method', 'unified');
        $select->addParam('hl.encoder', 'html');
        $select->addParam('hl.tag.pre', '<mark>');
        $select->addParam('hl.tag.post', '</mark>');
        $select->addParam('hl.fragsize', self::EXCERPT_LENGTH);
        $select->addParam('hl.defaultSummary', 'false');
    }

    /**
     * @param array<string, mixed>        $fields
     * @param array<string, list<string>> $snippets
     * @param list<string>                $words
     *
     * @throws DateInvalidTimeZoneException
     * @throws DateMalformedStringException
     */
    private function hit(array $fields, array $snippets, array $words): SearchHit
    {
        $suffix = $this->suffix((string) $fields['lang']);
        $title = (string) ($fields['title_' . $suffix] ?? '');

        // what Solr did not mark is marked (or only cut) here
        $excerpt = $snippets['content_' . $suffix][0] ?? $snippets['summary_' . $suffix][0] ?? null;
        if (null === $excerpt) {
            $excerpt = $this->highlighter->excerpt((string) ($fields['content_' . $suffix] ?? ''), $words);
            if (null === $excerpt || !str_contains($excerpt, '<mark>')) {
                $excerpt = $this->highlighter->excerpt((string) ($fields['summary_' . $suffix] ?? ''), $words) ?? $excerpt;
            }
        }

        $date = null;
        if (is_string($fields['published_at'] ?? null)) {
            $date = new DateTimeImmutable($fields['published_at'])->setTimezone(new DateTimeZone(date_default_timezone_get()));
        }

        return new SearchHit(
            (string) $fields['id'],
            (string) $fields['type'],
            (string) $fields['lang'],
            $title,
            isset($fields['url']) ? (string) $fields['url'] : null,
            $date,
            (float) ($fields['score'] ?? 0),
            $snippets['title_' . $suffix][0] ?? $this->highlighter->highlight($title, $words),
            $excerpt,
        );
    }

    private function suffix(string $lang): string
    {
        $language = substr($lang, 0, strcspn($lang, '_-'));

        return in_array($language, self::ANALYZED_LANGUAGES, true) ? $language : self::OTHER_LANGUAGES;
    }

    /**
     * The names end up in field names: what is not a name of a facet matches nothing.
     */
    private function isName(string $name): bool
    {
        return 1 === preg_match(SearchDocument::NAME_PATTERN, $name);
    }
}
