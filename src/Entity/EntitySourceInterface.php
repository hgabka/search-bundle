<?php

namespace Hgabka\SearchBundle\Entity;

use Hgabka\SearchBundle\Document\SearchDocument;

/**
 * Tells what the documents of one Doctrine entity are. With autoconfiguration it only has to be a service: the
 * bundle rebuilds from it, and writes the documents again when the entity is saved or removed.
 *
 * The id of a document is "<type>:<id of the entity>:<language>".
 */
interface EntitySourceInterface
{
    /**
     * @return class-string
     */
    public function getEntityClass(): string;

    /**
     * The type of the documents, also the name of the source; e.g. "product".
     */
    public function getType(): string;

    /**
     * @return list<string>
     */
    public function getLanguages(): array;

    /**
     * Every entity for a full rebuild (e.g. the toIterable() of a query).
     *
     * @return iterable<object>
     */
    public function findEntities(): iterable;

    /**
     * The document of an entity in a language; null: it has none in this one (or it is not to be found at all).
     * An entity that implements IndexableInterface and says it is not searchable is not asked for.
     *
     * @param string $id the id the document has to have
     */
    public function createDocument(object $entity, string $id, string $lang): ?SearchDocument;
}
