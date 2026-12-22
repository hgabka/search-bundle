<?php

namespace Hgabka\SearchBundle\Document;

use DateTimeImmutable;
use InvalidArgumentException;

use function sprintf;

/**
 * One searchable item as an engine stores it. It knows nothing about where it came from (a page, a product, ...).
 */
final readonly class SearchDocument
{
    /** The names of the types and of the facets: they end up in the field names and the index names of the engines */
    public const string NAME_PATTERN = '/^[a-z][a-z0-9_]*$/';

    public const int MAX_ID_LENGTH = 191;

    /** @var array<string, list<string>> */
    public array $facets;

    /**
     * @param string                      $id      unique in the whole index, so it contains the language too, e.g. "page:12:hu"
     * @param string                      $type    the kind of the item, e.g. "page"
     * @param string                      $lang    the language of the texts, e.g. "hu"
     * @param string                      $title   plain text
     * @param string                      $summary plain text
     * @param string                      $content plain text
     * @param float                       $boost   multiplies the relevance, 1.0 is neutral
     * @param array<string, list<string>> $facets  facet name => values
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        public string $id,
        public string $type,
        public string $lang,
        public string $title,
        public string $summary = '',
        public string $content = '',
        public ?string $url = null,
        public ?DateTimeImmutable $date = null,
        public float $boost = 1.0,
        array $facets = [],
    ) {
        if ('' === $id || mb_strlen($id) > self::MAX_ID_LENGTH) {
            throw new InvalidArgumentException(sprintf('The id of a document is 1-%d characters, "%s" given.', self::MAX_ID_LENGTH, $id));
        }
        if (1 !== preg_match(self::NAME_PATTERN, $type)) {
            throw new InvalidArgumentException(sprintf('Invalid document type "%s".', $type));
        }
        if (1 !== preg_match('/^[a-z]{2,3}([_-][A-Za-z0-9]+)?$/', $lang)) {
            throw new InvalidArgumentException(sprintf('Invalid language "%s".', $lang));
        }
        if (!is_finite($boost) || $boost <= 0) {
            throw new InvalidArgumentException('The boost of a document is a positive number.');
        }

        $normalized = [];
        foreach ($facets as $name => $values) {
            if (1 !== preg_match(self::NAME_PATTERN, $name)) {
                throw new InvalidArgumentException(sprintf('Invalid facet name "%s".', $name));
            }
            $values = array_values(array_unique(array_filter($values, static fn (string $value): bool => '' !== $value)));
            if ([] !== $values) {
                $normalized[$name] = $values;
            }
        }
        $this->facets = $normalized;
    }
}
