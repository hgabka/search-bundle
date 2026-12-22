<?php

namespace Hgabka\SearchBundle\Frontend;

/**
 * A filter of the search page.
 */
final readonly class FacetGroup
{
    /**
     * @param list<FacetOption> $options
     */
    public function __construct(public string $name, public string $label, public array $options)
    {
    }
}
