<?php

namespace Hgabka\SearchBundle\Entity;

/**
 * For a source whose documents have something of other entities too (e.g. translations): a change of those
 * writes the documents again.
 */
interface RelatedEntitySourceInterface extends EntitySourceInterface
{
    /**
     * The entity of the source the changed object is a part of; null: the change does not matter.
     * The entity itself does not have to be handled.
     */
    public function entityOf(object $changed): ?object;
}
