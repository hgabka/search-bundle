<?php

namespace Hgabka\SearchBundle\Entity;

/**
 * An entity of a source has changed: its documents are to be written again or removed.
 * Route it to an async transport to do it in the background.
 */
final readonly class ReindexEntity
{
    public function __construct(public string $source, public int|string $entityId)
    {
    }
}
