<?php

namespace Hgabka\SearchBundle\Frontend;

/**
 * A value of a filter.
 */
final readonly class FacetOption
{
    /**
     * @param array<string, mixed> $params the query string that switches it on or off
     */
    public function __construct(
        public string $value,
        public string $label,
        public int $count,
        public bool $selected,
        public array $params,
    ) {
    }
}
