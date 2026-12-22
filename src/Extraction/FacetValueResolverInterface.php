<?php

namespace Hgabka\SearchBundle\Extraction;

/**
 * Tells the facet value of an object (e.g. of a related entity). With autoconfiguration it only has to be a service.
 */
interface FacetValueResolverInterface
{
    public function supports(object $value): bool;

    /**
     * @return null|string null: the object is not a value of the facet
     */
    public function resolve(object $value, string $lang): ?string;
}
