<?php

namespace Hgabka\SearchBundle\Query;

use Hgabka\SearchBundle\Highlight\TextFolder;
use InvalidArgumentException;

use function array_slice;
use function sprintf;

/**
 * A search in the words of no particular engine.
 */
final readonly class SearchQuery
{
    public const int MAX_TERM_LENGTH = 255;

    public const int MAX_LIMIT = 200;

    private const int MAX_WORDS = 10;

    public string $term;

    /**
     * @param string                      $term    what the visitor typed; empty: every document matches (browsing by the filters)
     * @param null|string                 $lang    only this language; null: every language
     * @param list<string>                $types   only these types of documents; empty: every type
     * @param array<string, list<string>> $filters facet name => values; a document matches when it has one of the values of each facet
     * @param list<string>                $facets  the facets to count in the result; the counts of a facet
     *                                             leave its own filter out, so the other values stay choosable
     * @param int                         $page    from 1
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        string $term,
        public ?string $lang = null,
        public array $types = [],
        public array $filters = [],
        public array $facets = [],
        public int $page = 1,
        public int $limit = 10,
        public SearchSort $sort = SearchSort::Relevance,
    ) {
        if ($page < 1) {
            throw new InvalidArgumentException('The page starts from 1.');
        }
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw new InvalidArgumentException(sprintf('The limit is between 1 and %d.', self::MAX_LIMIT));
        }

        // the term comes from the visitor: it is cleaned, never refused
        $term = mb_check_encoding($term, 'UTF-8') ? $term : '';
        $term = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $term));
        $this->term = rtrim(mb_substr($term, 0, self::MAX_TERM_LENGTH));
    }

    /**
     * The words of the term the engines search: lowercase, without punctuation and operators, at most ten.
     *
     * @return list<string>
     */
    public function words(): array
    {
        return array_slice(array_values(array_unique(array_map(mb_strtolower(...), TextFolder::words($this->term)))), 0, self::MAX_WORDS);
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->limit;
    }
}
