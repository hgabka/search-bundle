<?php

namespace Hgabka\SearchBundle\Extraction;

use Hgabka\SearchBundle\Attribute\SearchWeight;

/**
 * One property or method of a class to read, as a text and/or as a facet.
 *
 * @internal
 */
final readonly class SearchField
{
    /**
     * @param class-string $class     the class that declares the member
     * @param bool         $automatic found by its type, not marked: values that are addresses are left out
     */
    public function __construct(
        public string $class,
        public string $member,
        public bool $isMethod,
        public ?SearchWeight $weight = null,
        public ?string $facet = null,
        public bool $automatic = false,
    ) {
    }
}
