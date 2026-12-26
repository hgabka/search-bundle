<?php

namespace Hgabka\SearchBundle\Event;

use Hgabka\SearchBundle\Document\SearchDocument;

/**
 * A page or an entity is about to be indexed: a listener may replace the document (another boost, more text,
 * a facet), or set it to null to leave the item out. The id, the type and the language have to stay.
 */
final class DocumentEvent
{
    public function __construct(public ?SearchDocument $document, public readonly object $subject)
    {
    }
}
