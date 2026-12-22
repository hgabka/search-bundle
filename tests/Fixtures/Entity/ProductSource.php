<?php

namespace Hgabka\SearchBundle\Tests\Fixtures\Entity;

use Hgabka\SearchBundle\Document\SearchDocument;
use Hgabka\SearchBundle\Entity\EntitySourceInterface;
use InvalidArgumentException;

/**
 * Hungarian documents of every product, English ones of those with an even id.
 */
final readonly class ProductSource implements EntitySourceInterface
{
    /**
     * @param list<Product> $products
     */
    public function __construct(private array $products = [])
    {
    }

    public function getEntityClass(): string
    {
        return Product::class;
    }

    public function getType(): string
    {
        return 'product';
    }

    public function getLanguages(): array
    {
        return ['hu', 'en'];
    }

    public function findEntities(): iterable
    {
        return $this->products;
    }

    /**
     * @throws InvalidArgumentException
     */
    public function createDocument(object $entity, string $id, string $lang): ?SearchDocument
    {
        /** @var Product $entity */
        return 'en' === $lang && 0 !== $entity->id % 2 ? null : new SearchDocument($id, 'product', $lang, $entity->name);
    }
}
