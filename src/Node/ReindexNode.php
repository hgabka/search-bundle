<?php

namespace Hgabka\SearchBundle\Node;

/**
 * A page has changed: its documents are to be written again or removed. Route it to an async transport
 * to do it in the background.
 */
final readonly class ReindexNode
{
    public function __construct(public int $nodeId)
    {
    }
}
