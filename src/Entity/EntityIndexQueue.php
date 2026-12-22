<?php

namespace Hgabka\SearchBundle\Entity;

use ArrayObject;
use LogicException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\MessageBusInterface;
use Throwable;

/**
 * Collects the changed entities and sends them for indexing when the request, the command or the message
 * is over: once for each, and everything is in the database by then.
 */
final readonly class EntityIndexQueue implements EventSubscriberInterface
{
    /** @var ArrayObject<string, array{EntitySearchSource, object}> the new ones, without an id yet */
    private ArrayObject $entities;

    /** @var ArrayObject<string, ReindexEntity> */
    private ArrayObject $messages;

    public function __construct(private MessageBusInterface $bus, private ?LoggerInterface $logger = null)
    {
        $this->entities = self::emptyEntities();
        $this->messages = self::emptyMessages();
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
     * @throws LogicException
     */
    public function add(EntitySearchSource $source, object $entity): void
    {
        // a removed one loses its id by the time the queue is sent
        $id = $source->entityId($entity);
        if (null === $id) {
            $this->entities[$source->getName() . ':' . spl_object_id($entity)] = [$source, $entity];

            return;
        }
        $this->messages[$source->getName() . ':' . $id] = new ReindexEntity($source->getName(), $id);
    }

    /**
     * @throws LogicException
     */
    public function flush(): void
    {
        foreach ($this->entities as [$source, $entity]) {
            // still none: it was never saved
            if (null !== $source->entityId($entity)) {
                $this->add($source, $entity);
            }
        }
        $messages = $this->messages->getArrayCopy();
        $this->entities->exchangeArray([]);
        $this->messages->exchangeArray([]);

        foreach ($messages as $key => $message) {
            try {
                $this->bus->dispatch($message);
            } catch (Throwable $e) {
                // the saving is done, a search server that is down must not break it
                $this->logger?->error('{entity} could not be indexed: {message}', ['entity' => $key, 'message' => $e->getMessage(), 'exception' => $e]);
            }
        }
    }

    /**
     * @return ArrayObject<string, array{EntitySearchSource, object}>
     */
    private static function emptyEntities(): ArrayObject
    {
        return new ArrayObject();
    }

    /**
     * @return ArrayObject<string, ReindexEntity>
     */
    private static function emptyMessages(): ArrayObject
    {
        return new ArrayObject();
    }
}
