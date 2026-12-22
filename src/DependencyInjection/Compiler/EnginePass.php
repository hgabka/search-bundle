<?php

namespace Hgabka\SearchBundle\DependencyInjection\Compiler;

use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use LogicException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;

use function is_string;
use function sprintf;

/**
 * Makes SearchEngineInterface the engine the config names, from those registered (the ones of the bundle and of the project).
 */
final readonly class EnginePass implements CompilerPassInterface
{
    public const string TAG = 'hgabka_search.engine';

    /**
     * @throws LogicException
     * @throws InvalidArgumentException
     * @throws ParameterNotFoundException
     * @throws ServiceNotFoundException
     */
    public function process(ContainerBuilder $container): void
    {
        $engines = [];
        foreach (array_keys($container->findTaggedServiceIds(self::TAG)) as $id) {
            $class = $container->getParameterBag()->resolveValue($container->findDefinition($id)->getClass() ?? $id);
            if (!is_string($class) || !is_subclass_of($class, SearchEngineInterface::class)) {
                throw new LogicException(sprintf('The service "%s" is tagged "%s", it has to implement %s.', $id, self::TAG, SearchEngineInterface::class));
            }

            $name = $class::getName();
            if (isset($engines[$name])) {
                throw new LogicException(sprintf('Two search engines are named "%s": "%s" and "%s".', $name, $engines[$name], $id));
            }
            $engines[$name] = $id;
        }

        $chosen = $container->getParameter('hgabka_search.engine');
        if (!is_string($chosen) || !isset($engines[$chosen])) {
            throw new LogicException(sprintf('There is no search engine "%s" (hgabka_search.engine). Registered: %s.', is_string($chosen) ? $chosen : get_debug_type($chosen), [] === $engines ? 'none' : implode(', ', array_keys($engines))));
        }

        $container->setAlias(SearchEngineInterface::class, $engines[$chosen]);
    }
}
