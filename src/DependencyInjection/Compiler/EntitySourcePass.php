<?php

namespace Hgabka\SearchBundle\DependencyInjection\Compiler;

use Hgabka\SearchBundle\Entity\EntityChangeListener;
use Hgabka\SearchBundle\Entity\EntityIndexQueue;
use Hgabka\SearchBundle\Entity\EntitySearchSource;
use Hgabka\SearchBundle\Entity\ReindexEntityHandler;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\BadMethodCallException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Registers a search source for every source of entities. Without any nothing watches the flushes, and
 * Messenger is not needed for it.
 */
final readonly class EntitySourcePass implements CompilerPassInterface
{
    /** The sources of the project */
    public const string TAG = 'hgabka_search.entity_source';

    /** What the bundle makes of them */
    public const string SEARCH_SOURCE_TAG = 'hgabka_search.entity_search_source';

    /**
     * @throws BadMethodCallException
     */
    public function process(ContainerBuilder $container): void
    {
        $sources = array_keys($container->findTaggedServiceIds(self::TAG));
        if ([] === $sources) {
            foreach ([EntityChangeListener::class, EntityIndexQueue::class, ReindexEntityHandler::class] as $id) {
                $container->removeDefinition($id);
            }

            return;
        }

        foreach ($sources as $id) {
            $container->setDefinition(
                'hgabka_search.entity_search_source.' . $id,
                new Definition(EntitySearchSource::class, [new Reference($id), new Reference('doctrine.orm.entity_manager'), new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
                    ->addTag(self::SEARCH_SOURCE_TAG)
                    ->addTag('hgabka_search.source'),
            );
        }
    }
}
