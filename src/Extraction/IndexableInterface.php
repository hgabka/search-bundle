<?php

namespace Hgabka\SearchBundle\Extraction;

/**
 * An object that decides itself whether it is searched at all.
 */
interface IndexableInterface
{
    public function isSearchable(): bool;
}
