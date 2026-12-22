<?php

namespace Hgabka\SearchBundle\Frontend;

/**
 * The names a visitor sees for the values of a facet. With autoconfiguration it only has to be a service;
 * a value no resolver names is shown as it is.
 */
interface FacetLabelResolverInterface
{
    /**
     * @param null|string  $taxonomy the taxonomy of the facet in the config
     * @param list<string> $values
     *
     * @return array<string, string> value => name, of those the resolver knows
     */
    public function labels(string $facet, ?string $taxonomy, array $values, string $lang): array;
}
