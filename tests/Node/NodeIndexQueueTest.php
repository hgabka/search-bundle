<?php

namespace Hgabka\SearchBundle\Tests\Node;

use ArrayObject;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\UnitOfWork;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\SearchBundle\Node\NodeChangeListener;
use Hgabka\SearchBundle\Node\NodeIndexQueue;
use Hgabka\SearchBundle\Node\ReindexNode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[CoversClass(NodeIndexQueue::class)]
#[CoversClass(NodeChangeListener::class)]
final class NodeIndexQueueTest extends TestCase
{
    /** @var ArrayObject<int, int> */
    private ArrayObject $sent;

    protected function setUp(): void
    {
        $this->sent = new ArrayObject();
    }

    public function testEachChangedPageIsSentOnceWhenTheWorkIsOver(): void
    {
        $queue = new NodeIndexQueue($this->bus());
        $listener = new NodeChangeListener($queue);

        $newId = null;
        $new = $this->createStub(Node::class);
        $new->method('getId')->willReturnCallback(static function () use (&$newId): ?int {
            return $newId;
        });
        $translation = $this->createStub(NodeTranslation::class);
        $translation->method('getNode')->willReturn($this->node(2));

        $listener->onFlush($this->flush([$new, new stdClass()], [$this->node(1), $translation], [$this->node(3)]));
        $listener->onFlush($this->flush([], [$translation], []));
        self::assertSame([], $this->sent->getArrayCopy());

        // the id of the new page is there after the flush
        $newId = 4;
        $queue->flush();
        self::assertEqualsCanonicalizing([1, 2, 3, 4], $this->sent->getArrayCopy());

        $queue->flush();
        self::assertCount(4, $this->sent);
    }

    public function testAFailingIndexingDoesNotBreakTheRequest(): void
    {
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willThrowException(new RuntimeException('The server is down'));
        $queue = new NodeIndexQueue($bus);
        $queue->addId(1);

        $queue->flush();

        $this->expectNotToPerformAssertions();
    }

    private function bus(): MessageBusInterface
    {
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (ReindexNode $message): Envelope {
            $this->sent[] = $message->nodeId;

            return new Envelope($message);
        });

        return $bus;
    }

    private function node(int $id): Node
    {
        $node = $this->createStub(Node::class);
        $node->method('getId')->willReturn($id);

        return $node;
    }

    /**
     * @param list<object> $inserted
     * @param list<object> $updated
     * @param list<object> $deleted
     */
    private function flush(array $inserted, array $updated, array $deleted): OnFlushEventArgs
    {
        $unitOfWork = $this->createStub(UnitOfWork::class);
        $unitOfWork->method('getScheduledEntityInsertions')->willReturn($inserted);
        $unitOfWork->method('getScheduledEntityUpdates')->willReturn($updated);
        $unitOfWork->method('getScheduledEntityDeletions')->willReturn($deleted);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getUnitOfWork')->willReturn($unitOfWork);

        return new OnFlushEventArgs($em);
    }
}
