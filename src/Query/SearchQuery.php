<?php

namespace Hgabka\SearchBundle\Query;

use Hgabka\SearchBundle\Highlight\TextFolder;
use InvalidArgumentException;

use function in_array;
use function sprintf;

use const PREG_SPLIT_DELIM_CAPTURE;
use const PREG_SPLIT_NO_EMPTY;

/**
 * A search in the words of no particular engine.
 */
final readonly class SearchQuery
{
    public const int MAX_TERM_LENGTH = 255;

    public const int MAX_LIMIT = 200;

    private const int MAX_WORDS = 10;

    private const array OR_OPERATORS = ['OR', 'VAGY', '|'];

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
     * A copy with another term, e.g. with a synonym added.
     */
    public function withTerm(string $term): self
    {
        return new self($term, $this->lang, $this->types, $this->filters, $this->facets, $this->page, $this->limit, $this->sort);
    }

    /**
     * @param list<string> $types
     */
    public function withTypes(array $types): self
    {
        return new self($this->term, $this->lang, $types, $this->filters, $this->facets, $this->page, $this->limit, $this->sort);
    }

    /**
     * @param list<string> $values
     */
    public function withFilter(string $facet, array $values): self
    {
        return new self($this->term, $this->lang, $this->types, [$facet => $values] + $this->filters, $this->facets, $this->page, $this->limit, $this->sort);
    }

    public function withSort(SearchSort $sort): self
    {
        return new self($this->term, $this->lang, $this->types, $this->filters, $this->facets, $this->page, $this->limit, $sort);
    }

    /**
     * The words of the term: lowercase, without punctuation, at most ten.
     *
     * @return list<string>
     */
    public function words(): array
    {
        return array_values(array_unique(array_merge([], ...$this->wordGroups())));
    }

    /**
     * What has to be found: every group, and of a group any of its words. "OR", "VAGY" (in capitals)
     * or "|" between two words puts them in one group: "a b OR c" is "a" and ("b" or "c").
     * Elsewhere "OR" and "VAGY" are words like the others.
     *
     * @return list<list<string>>
     */
    public function wordGroups(): array
    {
        $tokens = preg_split('/\s+|(\|)/u', $this->term, -1, PREG_SPLIT_NO_EMPTY | PREG_SPLIT_DELIM_CAPTURE) ?: [];

        $groups = [];
        $count = 0;
        $alternative = false;
        foreach ($tokens as $index => $token) {
            // an operator has a word before it and something after it
            if ([] !== $groups && isset($tokens[$index + 1]) && in_array($token, self::OR_OPERATORS, true)) {
                $alternative = true;

                continue;
            }

            foreach (TextFolder::words($token) as $word) {
                if ($count >= self::MAX_WORDS) {
                    break 2;
                }
                $word = mb_strtolower($word);
                if ($alternative) {
                    $groups[array_key_last($groups)][] = $word;
                } else {
                    $groups[] = [$word];
                }
                $alternative = false;
                ++$count;
            }
        }

        return $groups;
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->limit;
    }
}
