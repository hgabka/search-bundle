<?php

namespace Hgabka\SearchBundle\Tests\Entity;

use LogicException;
use Doctrine\DBAL\DriverManager;
use Hgabka\SearchBundle\Document\SearchDocument;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Hgabka\SearchBundle\Entity\EntityChangeListener;
use Hgabka\SearchBundle\Entity\EntityIndexQueue;
use Hgabka\SearchBundle\Entity\EntitySearchSource;
use Hgabka\SearchBundle\Entity\ReindexEntity;
use Hgabka\SearchBundle\Entity\ReindexEntityHandler;
use Hgabka\SearchBundle\Tests\Fixtures\CollectingEngine;
use Hgabka\SearchBundle\Tests\Fixtures\Entity\Product;
use Hgabka\SearchBundle\Tests\Fixtures\Entity\ProductSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Throwable;

/**
 * With a real entity manager, from the flush to the engine.
 */
#[CoversClass(EntitySearchSource::class)]
#[CoversClass(EntityChangeListener::class)]
#[CoversClass(EntityIndexQueue::class)]
#[CoversClass(ReindexEntityHandler::class)]
#[RequiresPhpExtension('pdo_sqlite')]
final class EntitySourceTest extends TestCase
{
    /**
     * @throws Throwable
     */
    public function testTheIndexFollowsTheEntity(): void
    {
        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__ . '/../Fixtures/Entity'], true);
        $config->enableNativeLazyObjects(true);
        $em = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config);
        new SchemaTool($em)->createSchema([$em->getClassMetadata(Product::class)]);

        $engine = new CollectingEngine();
        $source = new EntitySearchSource(new ProductSource(), $em);
        $handler = new ReindexEntityHandler([$source], $engine);
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static function (ReindexEntity $message) use ($handler): Envelope {
            $handler($message);

            return new Envelope($message);
        });
        $queue = new EntityIndexQueue($bus);
        $em->getEventManager()->addEventListener(Events::onFlush, new EntityChangeListener([$source], $queue));

        $calls = static function () use ($queue, $engine): array {
            $queue->flush();
            $calls = $engine->calls->getArrayCopy();
            $engine->calls->exchangeArray([]);

            return $calls;
        };

        $product = new Product();
        $em->persist($product);
        $em->flush();
        self::assertSame(['delete product:1:en', 'index product:1:hu'], $calls());

        $product->name = 'Renamed';
        $em->flush();
        self::assertSame(['delete product:1:en', 'index product:1:hu'], $calls());

        $product->active = false;
        $em->flush();
        self::assertSame(['delete product:1:hu product:1:en'], $calls());

        $em->remove($product);
        $em->flush();
        self::assertSame(['delete product:1:hu product:1:en'], $calls());
    }

    /**
     * @throws LogicException
     */
    public function testDocumentsForARebuild(): void
    {
        $products = [new Product(), new Product(), new Product(), new Product()];
        foreach ([1, 2, 3] as $i => $id) {
            $products[$i]->id = $id;
        }
        $products[2]->active = false;
        $metadata = $this->createStub(ClassMetadata::class);
        $metadata->method('getIdentifierValues')->willReturnCallback(static fn (Product $p): array => null === $p->id ? [] : ['id' => $p->id]);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getClassMetadata')->willReturn($metadata);
        $source = new EntitySearchSource(new ProductSource($products), $em);

        $ids = static fn (iterable $documents): array => array_map(static fn (SearchDocument $d): string => $d->id, iterator_to_array($documents, false));

        self::assertSame(['product:1:hu', 'product:2:hu', 'product:2:en'], $ids($source->getDocuments()));
        self::assertSame(['product:2:en'], $ids($source->getDocuments('en')));
        self::assertSame(['product'], $source->getTypes());
    }
}
