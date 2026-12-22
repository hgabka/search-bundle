<?php

namespace Hgabka\SearchBundle\Attribute;

use Attribute;

/**
 * The value of the property (or of the public method) is searched. In a class with at least one of these
 * only the marked ones are, otherwise every string and text field of the entity.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD)]
final readonly class Searchable
{
    public function __construct(public SearchWeight $weight = SearchWeight::Content)
    {
    }
}
