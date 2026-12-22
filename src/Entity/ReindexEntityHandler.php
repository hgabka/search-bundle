<?php

namespace Hgabka\SearchBundle\Entity;

use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\ORMInvalidArgumentException;
use Hgabka\SearchBundle\Document\SearchDocument;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;

/**
 * Brings the documents of an entity, in every language, to what the database has now: the same for a new,
 * a changed and a removed one, and after a rolled back flush.
 */
final readonly class ReindexEntityHandler
{
    /**
     * @param iterable<EntitySearchSource> $sources
     */
    public function __construct(
        private iterable $sources,
        private SearchEngineInterface $engine,
    ) {
    }

    /**
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     */
    public function __invoke(ReindexEntity $message): void
    {
        foreach ($this->sources as $source) {
            if ($source->getName() !== $message->source) {
                continue;
            }

            $entity = $source->find($message->entityId);
            $documents = null === $entity ? [] : $source->documentsOf($entity, $message->entityId);

            // the languages the entity has no document in any more
            $written = array_map(static fn (SearchDocument $document): string => $document->id, $documents);
            $this->engine->delete(array_values(array_diff($source->documentIds($message->entityId), $written)));
            $this->engine->index($documents);
        }
    }
}
