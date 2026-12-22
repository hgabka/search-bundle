<?php

namespace Hgabka\SearchBundle\Engine;

use Hgabka\SearchBundle\Document\SearchDocument;

/**
 * An engine that can replace its whole content while the searches still see the old one.
 */
interface RebuildableEngineInterface extends SearchEngineInterface
{
    /**
     * Replaces every document with these. When it fails, the old content stays.
     *
     * @param iterable<SearchDocument> $documents
     */
    public function rebuild(iterable $documents): void;
}
