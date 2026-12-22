<?php

namespace Hgabka\SearchBundle\Extraction;

/**
 * An object that adds to what is read from its fields, e.g. data of other objects.
 */
interface SearchContentProviderInterface
{
    public function addSearchContent(SearchContent $content, string $lang): void;
}
