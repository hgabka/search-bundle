<?php

namespace Hgabka\SearchBundle\Entity;

use Doctrine\ORM\Event\OnFlushEventArgs;
use LogicException;

/**
 * Notes the entities of the sources a flush writes, removes or changes a collection of.
 */
final readonly class EntityChangeListener
{
    /**
     * @param iterable<EntitySearchSource> $sources
     */
    public function __construct(private iterable $sources, private EntityIndexQueue $queue)
    {
    }

    /**
     * @throws LogicException
     */
    public function onFlush(OnFlushEventArgs $args): void
    {
        $unitOfWork = $args->getObjectManager()->getUnitOfWork();

        $changed = [
            ...array_values($unitOfWork->getScheduledEntityInsertions()),
            ...array_values($unitOfWork->getScheduledEntityUpdates()),
            ...array_values($unitOfWork->getScheduledEntityDeletions()),
        ];
        // a change of a many to many (e.g. the tags) updates no entity
        foreach ([...array_values($unitOfWork->getScheduledCollectionUpdates()), ...array_values($unitOfWork->getScheduledCollectionDeletions())] as $collection) {
            if (null !== $collection->getOwner()) {
                $changed[] = $collection->getOwner();
            }
        }

        foreach ($this->sources as $source) {
            foreach ($changed as $object) {
                $entity = $source->entityOf($object);
                if (null !== $entity) {
                    $this->queue->add($source, $entity);
                }
            }
        }
    }
}
