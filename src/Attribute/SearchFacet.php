<?php

namespace Hgabka\SearchBundle\Attribute;

use Attribute;

/**
 * The value of the property (or of the public method) can be filtered and counted by.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD)]
final readonly class SearchFacet
{
    /**
     * @param null|string $name the name of the facet; empty: the name of the property in snake case
     */
    public function __construct(public ?string $name = null)
    {
    }
}
