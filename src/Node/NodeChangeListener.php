<?php

namespace Hgabka\SearchBundle\Node;

use Doctrine\ORM\Event\OnFlushEventArgs;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;

/**
 * Notes the pages a flush writes. Every way of changing a page saves its node or its translation
 * (publishing, the editor, the scheduled tasks, moving, deleting), so no event of the pages is needed.
 */
final readonly class NodeChangeListener
{
    public function __construct(private NodeIndexQueue $queue)
    {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $unitOfWork = $args->getObjectManager()->getUnitOfWork();

        foreach ([$unitOfWork->getScheduledEntityInsertions(), $unitOfWork->getScheduledEntityUpdates(), $unitOfWork->getScheduledEntityDeletions()] as $entities) {
            foreach ($entities as $entity) {
                $node = $entity instanceof NodeTranslation ? $entity->getNode() : $entity;
                if (!$node instanceof Node) {
                    continue;
                }
                // a removed one loses its id by the time the queue is sent
                if (null !== $node->getId()) {
                    $this->queue->addId($node->getId());
                } else {
                    $this->queue->add($node);
                }
            }
        }
    }
}
