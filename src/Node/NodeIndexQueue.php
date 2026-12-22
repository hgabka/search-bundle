<?php

namespace Hgabka\SearchBundle\Node;

use ArrayObject;
use Hgabka\NodeBundle\Entity\Node;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\MessageBusInterface;
use Throwable;

/**
 * Collects the changed pages and sends them for indexing when the request, the command or the message
 * is over: a publishing saves many times, and everything is in the database by then.
 */
final readonly class NodeIndexQueue implements EventSubscriberInterface
{
    /** @var ArrayObject<int, Node> by the id of the object */
    private ArrayObject $nodes;

    /** @var ArrayObject<int, true> the ids of the pages that are not there as objects any more */
    private ArrayObject $ids;

    public function __construct(private MessageBusInterface $bus, private ?LoggerInterface $logger = null)
    {
        $this->nodes = self::emptyNodes();
        $this->ids = self::emptyIds();
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::TERMINATE => 'flush',
            ConsoleEvents::TERMINATE => 'flush',
            WorkerMessageHandledEvent::class => 'flush',
        ];
    }

    /**
     * A new page has no id yet, so the object is kept.
     */
    public function add(Node $node): void
    {
        $this->nodes[spl_object_id($node)] = $node;
    }

    public function addId(int $id): void
    {
        $this->ids[$id] = true;
    }

    public function flush(): void
    {
        foreach ($this->nodes as $node) {
            if (null !== $node->getId()) {
                $this->addId($node->getId());
            }
        }
        $ids = array_keys($this->ids->getArrayCopy());
        $this->nodes->exchangeArray([]);
        $this->ids->exchangeArray([]);

        foreach ($ids as $id) {
            try {
                $this->bus->dispatch(new ReindexNode($id));
            } catch (Throwable $e) {
                // the saving of the page is done, a search server that is down must not break it
                $this->logger?->error('The page {id} could not be indexed: {message}', ['id' => $id, 'message' => $e->getMessage(), 'exception' => $e]);
            }
        }
    }

    /**
     * @return ArrayObject<int, Node>
     */
    private static function emptyNodes(): ArrayObject
    {
        return new ArrayObject();
    }

    /**
     * @return ArrayObject<int, true>
     */
    private static function emptyIds(): ArrayObject
    {
        return new ArrayObject();
    }
}
