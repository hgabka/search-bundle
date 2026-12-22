<?php

namespace Hgabka\SearchBundle\Node;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\ORMInvalidArgumentException;
use Exception;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use LogicException;
use ReflectionException;
use Symfony\Component\PropertyAccess\Exception\AccessException;
use Symfony\Component\PropertyAccess\Exception\UnexpectedTypeException;

/**
 * Brings the documents of a page, in every language, to what the database has now: the same for
 * publishing, unpublishing, moving and deleting.
 */
final readonly class ReindexNodeHandler
{
    public function __construct(
        private EntityManagerInterface $em,
        private NodeDocumentBuilder $builder,
        private SearchEngineInterface $engine,
    ) {
    }

    /**
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     * @throws LogicException
     * @throws ReflectionException
     * @throws AccessException
     * @throws UnexpectedTypeException
     * @throws Exception
     */
    public function __invoke(ReindexNode $message): void
    {
        $node = $this->em->find(Node::class, $message->nodeId);

        $documents = [];
        $removed = [];
        foreach ($this->builder->getLocales() as $lang) {
            $translation = $node?->getNodeTranslation($lang, true);
            $document = null === $translation ? null : $this->builder->build($translation);
            if (null === $document) {
                $removed[] = NodeDocumentBuilder::id($this->builder->getType(), $message->nodeId, $lang);
            } else {
                $documents[] = $document;
            }
        }

        if ([] !== $removed) {
            $this->engine->delete($removed);
        }
        if ([] !== $documents) {
            $this->engine->index($documents);
        }
    }
}
