<?php

namespace Hgabka\SearchBundle\Tests\DependencyInjection;

use Hgabka\SearchBundle\DependencyInjection\Compiler\EnginePass;
use Hgabka\SearchBundle\DependencyInjection\Compiler\EntitySourcePass;
use Hgabka\SearchBundle\Entity\ReindexEntity;
use Hgabka\SearchBundle\Entity\ReindexEntityHandler;
use Hgabka\SearchBundle\HgabkaSearchBundle;
use Hgabka\SearchBundle\Tests\Fixtures\CollectingEngine;
use Hgabka\SearchBundle\Tests\Fixtures\Entity\ProductSource;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\BadMethodCallException;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\DependencyInjection\MessengerPass;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;
use Throwable;

/**
 * Compiled together with Messenger, in the order of an application: its pass is added by the framework bundle,
 * before the bundles.
 */
#[CoversClass(EntitySourcePass::class)]
final class EntitySourcePassTest extends TestCase
{
    /**
     * @throws BadMethodCallException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws Throwable
     */
    #[TestWith([false])]
    #[TestWith([true])]
    public function testTheContainerCompilesWithMessenger(bool $withSource): void
    {
        $container = new ContainerBuilder();
        $container->addCompilerPass(new MessengerPass());
        new HgabkaSearchBundle()->build($container);

        $container->register('messenger.bus.default', MessageBus::class)->addArgument([])->addTag('messenger.bus')->setPublic(true);
        // what uses the handlers MessengerPass collects, as in an application
        $container->register('messenger.bus.default.middleware.handle_message', HandleMessageMiddleware::class)->addArgument(null)->setPublic(true);
        $container->register('doctrine.orm.entity_manager', stdClass::class)->setSynthetic(true)->setPublic(true);
        $container->register(ReindexEntityHandler::class, ReindexEntityHandler::class)
            ->setArguments([[], new Reference('doctrine.orm.entity_manager')])
            ->addTag('messenger.message_handler', ['handles' => ReindexEntity::class])
            ->setPublic(true);
        $container->setParameter('hgabka_search.engine', CollectingEngine::getName());
        $container->register(CollectingEngine::class, CollectingEngine::class)->addTag(EnginePass::TAG);
        if ($withSource) {
            $container->register(ProductSource::class, ProductSource::class)->addTag(EntitySourcePass::TAG);
        }

        $container->compile();

        self::assertSame($withSource, $container->hasDefinition(ReindexEntityHandler::class));
    }
}
