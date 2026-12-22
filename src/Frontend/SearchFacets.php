<?php

namespace Hgabka\SearchBundle\Frontend;

use Hgabka\SearchBundle\Query\SearchResult;

use function in_array;
use function is_array;
use function is_string;

/**
 * The filters of the search page: what the query string chooses, and what the page shows of it.
 */
final readonly class SearchFacets
{
    /** The chosen values of a facet that are taken */
    private const int MAX_CHOSEN = 20;

    /**
     * @param array<string, array{label: null|string, taxonomy: null|string}> $facets         name => settings, in the order of the page
     * @param iterable<FacetLabelResolverInterface>                           $labelResolvers
     */
    public function __construct(private array $facets = [], private iterable $labelResolvers = [])
    {
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->facets);
    }

    /**
     * The values chosen in the query string ("?tags[]=a&tags[]=b"); what is not of that shape is ignored.
     *
     * @param array<array-key, mixed> $query
     *
     * @return array<string, list<string>>
     */
    public function filters(array $query): array
    {
        $filters = [];
        foreach ($this->names() as $name) {
            $values = is_array($query[$name] ?? null) ? $query[$name] : [];
            $values = array_values(array_unique(array_filter($values, static fn (mixed $value): bool => is_string($value) && '' !== $value && mb_check_encoding($value, 'UTF-8'))));
            if ([] !== $values) {
                $filters[$name] = array_slice($values, 0, self::MAX_CHOSEN);
            }
        }

        return $filters;
    }

    /**
     * The groups that have something to show: the values with hits, and the chosen ones (to switch them off).
     *
     * @return list<FacetGroup>
     */
    public function groups(SearchResult $result): array
    {
        $query = $result->query;
        $base = ('' === $query->term ? [] : ['q' => $query->term]) + $query->filters;

        $groups = [];
        foreach ($this->facets as $name => $settings) {
            $counts = $result->facets[$name] ?? [];
            $chosen = $query->filters[$name] ?? [];
            foreach ($chosen as $value) {
                $counts[$value] ??= 0;
            }
            if ([] === $counts) {
                continue;
            }

            // a number as an array key is an integer
            $values = array_map(strval(...), array_keys($counts));
            $labels = $this->labels($name, $settings['taxonomy'], $values, (string) $query->lang);

            $options = [];
            foreach ($values as $value) {
                $selected = in_array($value, $chosen, true);
                $params = $base;
                // the first page of the new list
                $params[$name] = $selected ? array_values(array_diff($chosen, [$value])) : [...$chosen, $value];
                if ([] === $params[$name]) {
                    unset($params[$name]);
                }
                $options[] = new FacetOption($value, $labels[$value] ?? $value, $counts[$value], $selected, $params);
            }

            $groups[] = new FacetGroup($name, $settings['label'] ?? $name, $options);
        }

        return $groups;
    }

    /**
     * @param list<string> $values
     *
     * @return array<string, string>
     */
    private function labels(string $name, ?string $taxonomy, array $values, string $lang): array
    {
        $labels = [];
        foreach ($this->labelResolvers as $resolver) {
            $labels += $resolver->labels($name, $taxonomy, $values, $lang);
        }

        return $labels;
    }
}
