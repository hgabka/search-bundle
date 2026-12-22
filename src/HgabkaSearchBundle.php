<?php

namespace Hgabka\SearchBundle;

use Hgabka\SearchBundle\DependencyInjection\Compiler\EnginePass;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

class HgabkaSearchBundle extends AbstractBundle
{
    protected string $extensionAlias = 'hgabka_search';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('engine')
                    ->info('The name of the search engine; fixed at the build of the container (no env variable)')
                    ->defaultValue('database')
                    ->cannotBeEmpty()
                ->end()
            ->end()
        ;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()->set('hgabka_search.engine', $config['engine']);

        $builder->registerForAutoconfiguration(SearchEngineInterface::class)->addTag(EnginePass::TAG);
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new EnginePass());
    }
}
