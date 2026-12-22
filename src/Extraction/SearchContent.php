<?php

namespace Hgabka\SearchBundle\Extraction;

use DateTimeImmutable;
use Hgabka\SearchBundle\Attribute\SearchWeight;
use Hgabka\SearchBundle\Document\SearchDocument;
use InvalidArgumentException;

/**
 * The plain texts and facet values of a document while it is put together, maybe from many objects.
 */
final class SearchContent
{
    /** @var array<string, list<string>> the value of the weight => texts */
    private array $texts = [];

    /** @var array<string, list<string>> */
    private array $facets = [];

    public function add(SearchWeight $weight, string $text): void
    {
        if ('' !== $text) {
            $this->texts[$weight->value][] = $text;
        }
    }

    public function addFacet(string $name, string $value): void
    {
        $this->facets[$name][] = $value;
    }

    public function text(SearchWeight $weight): string
    {
        return implode(' ', array_unique($this->texts[$weight->value] ?? []));
    }

    /**
     * @return array<string, list<string>>
     */
    public function facets(): array
    {
        return array_map(static fn (array $values): array => array_values(array_unique($values)), $this->facets);
    }

    /**
     * Adds what a part of the item has, e.g. a page part of a page: the titles of a part are not the title
     * of the item, they become summary.
     */
    public function addPart(self $part): void
    {
        foreach (SearchWeight::cases() as $weight) {
            foreach ($part->texts[$weight->value] ?? [] as $text) {
                $this->add(SearchWeight::Title === $weight ? SearchWeight::Summary : $weight, $text);
            }
        }
        foreach ($part->facets as $name => $values) {
            foreach ($values as $value) {
                $this->addFacet($name, $value);
            }
        }
    }

    /**
     * @param null|string $title the title of the item when it is known from elsewhere; empty: the title texts
     *
     * @throws InvalidArgumentException
     */
    public function toDocument(string $id, string $type, string $lang, ?string $title = null, ?string $url = null, ?DateTimeImmutable $date = null, float $boost = 1.0): SearchDocument
    {
        $titles = $this->text(SearchWeight::Title);
        $summary = $this->text(SearchWeight::Summary);
        // with a title from elsewhere the title texts are still searched
        if (null !== $title && '' !== $titles && $titles !== $title) {
            $summary = trim($titles . ' ' . $summary);
        }

        return new SearchDocument($id, $type, $lang, $title ?? $titles, $summary, $this->text(SearchWeight::Content), $url, $date, $boost, $this->facets());
    }
}
