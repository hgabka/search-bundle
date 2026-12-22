<?php

namespace Hgabka\SearchBundle\Node;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\SearchBundle\Source\SearchSourceInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Every online page of the node tree.
 */
final readonly class NodeSearchSource implements SearchSourceInterface
{
    /** The entity manager is emptied this often, the whole site does not fit in the memory */
    private const int BATCH_SIZE = 50;

    public function __construct(
        private EntityManagerInterface $em,
        private NodeDocumentBuilder $builder,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function getName(): string
    {
        return 'node';
    }

    public function getTypes(): array
    {
        return [$this->builder->getType()];
    }

    public function getDocuments(?string $lang = null): iterable
    {
        $query = $this->em->getRepository(NodeTranslation::class)
            ->createQueryBuilder('nt')
            ->select('nt.id')
            ->innerJoin('nt.node', 'n')
            ->where('nt.online = true')
            ->andWhere('n.deleted = false')
            ->andWhere('nt.publicNodeVersion IS NOT NULL')
            ->orderBy('nt.id');
        if (null !== $lang) {
            $query->andWhere('nt.lang = :lang')->setParameter('lang', $lang);
        }
        /** @var list<int> $ids */
        $ids = $query->getQuery()->getSingleColumnResult();

        foreach ($ids as $position => $id) {
            if (0 === $position % self::BATCH_SIZE) {
                $this->em->clear();
            }

            try {
                $translation = $this->em->find(NodeTranslation::class, $id);
                $document = null === $translation ? null : $this->builder->build($translation);
            } catch (Throwable $e) {
                // one broken page does not stop the rebuild
                $this->logger?->error('The page of the node translation {id} could not be indexed: {message}', ['id' => $id, 'message' => $e->getMessage(), 'exception' => $e]);

                continue;
            }

            if (null !== $document) {
                yield $document;
            }
        }
    }
}
