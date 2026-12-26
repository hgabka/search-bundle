<?php

namespace Hgabka\SearchBundle\Entity;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\ORMInvalidArgumentException;
use Hgabka\SearchBundle\Document\SearchDocument;
use Hgabka\SearchBundle\Event\DocumentEvent;
use Hgabka\SearchBundle\Extraction\IndexableInterface;
use Hgabka\SearchBundle\Source\SearchSourceInterface;
use LogicException;
use Psr\EventDispatcher\EventDispatcherInterface;

use function count;
use function sprintf;

/**
 * The work with an EntitySourceInterface: one of these is registered for every one of them.
 */
final readonly class EntitySearchSource implements SearchSourceInterface
{
    public function __construct(
        private EntitySourceInterface $source,
        private EntityManagerInterface $em,
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
    }

    public function getName(): string
    {
        return $this->source->getType();
    }

    public function getTypes(): array
    {
        return [$this->source->getType()];
    }

    /**
     * @throws LogicException
     */
    public function getDocuments(?string $lang = null): iterable
    {
        foreach ($this->source->findEntities() as $entity) {
            $entityId = $this->entityId($entity);
            if (null !== $entityId) {
                yield from $this->documentsOf($entity, $entityId, $lang);
            }
        }
    }

    /**
     * The entity of the source that has to be written again when this object changes.
     */
    public function entityOf(object $changed): ?object
    {
        if (is_a($changed, $this->source->getEntityClass())) {
            return $changed;
        }

        return $this->source instanceof RelatedEntitySourceInterface ? $this->source->entityOf($changed) : null;
    }

    /**
     * The id of an entity; null while it has none.
     *
     * @throws LogicException
     */
    public function entityId(object $entity): int|string|null
    {
        $values = array_values($this->em->getClassMetadata($entity::class)->getIdentifierValues($entity));
        if (count($values) > 1) {
            throw new LogicException(sprintf('The search source "%s" needs an entity with a single id, %s has more.', $this->getName(), $entity::class));
        }

        return isset($values[0]) ? (is_int($values[0]) ? $values[0] : (string) $values[0]) : null;
    }

    /**
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     */
    public function find(int|string $entityId): ?object
    {
        return $this->em->find($this->source->getEntityClass(), $entityId);
    }

    /**
     * @return list<SearchDocument>
     */
    public function documentsOf(object $entity, int|string $entityId, ?string $lang = null): array
    {
        if ($entity instanceof IndexableInterface && !$entity->isSearchable()) {
            return [];
        }

        $documents = [];
        foreach ($this->source->getLanguages() as $language) {
            if (null !== $lang && $lang !== $language) {
                continue;
            }
            $document = $this->source->createDocument($entity, $this->documentId($entityId, $language), $language);
            if (null !== $document) {
                $event = new DocumentEvent($document, $entity);
                $this->dispatcher?->dispatch($event);
                $document = $event->document;
            }
            if (null !== $document) {
                $documents[] = $document;
            }
        }

        return $documents;
    }

    /**
     * The ids of the documents of an entity, in every language.
     *
     * @return list<string>
     */
    public function documentIds(int|string $entityId): array
    {
        return array_map(fn (string $lang): string => $this->documentId($entityId, $lang), $this->source->getLanguages());
    }

    private function documentId(int|string $entityId, string $lang): string
    {
        return $this->getName() . ':' . $entityId . ':' . $lang;
    }
}
