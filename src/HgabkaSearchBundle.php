<?php

namespace Hgabka\SearchBundle;

use Hgabka\SearchBundle\DependencyInjection\Compiler\EnginePass;
use Hgabka\SearchBundle\Engine\Database\DatabaseEngine;
use Hgabka\SearchBundle\Engine\Database\DatabaseSchema;
use Hgabka\SearchBundle\Engine\Database\DatabaseSchemaListener;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Extraction\ContentExtractor;
use Hgabka\SearchBundle\Extraction\FacetValueResolverInterface;
use Hgabka\SearchBundle\Extraction\HtmlToText;
use Hgabka\SearchBundle\Extraction\SearchMetadataProvider;
use Hgabka\SearchBundle\Highlight\Highlighter;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function sprintf;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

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
                ->arrayNode('database')
                    ->info('The settings of the "database" engine (MySQL, MariaDB)')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('connection')
                            ->info('The name of the Doctrine connection')
                            ->defaultValue('default')
                            ->cannotBeEmpty()
                        ->end()
                    ->end()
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

        $this->loadExtraction($container, $builder);

        // only the chosen engine is there: the others would ask for their clients, this one for its tables
        if (DatabaseEngine::getName() === $config['engine']) {
            $this->loadDatabaseEngine($config['database']['connection'], $container);
        }
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new EnginePass());
    }

    private function loadExtraction(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->registerForAutoconfiguration(FacetValueResolverInterface::class)->addTag('hgabka_search.facet_value_resolver');

        $services = $container->services();

        $services->set(HtmlToText::class);
        $services->set(SearchMetadataProvider::class)
            ->args([service('doctrine')->nullOnInvalid()])
        ;
        $services->set(ContentExtractor::class)
            ->args([service(SearchMetadataProvider::class), service(HtmlToText::class), service('property_accessor'), tagged_iterator('hgabka_search.facet_value_resolver')])
        ;
    }

    private function loadDatabaseEngine(string $connection, ContainerConfigurator $container): void
    {
        $services = $container->services();

        $services->set(Highlighter::class);
        $services->set(DatabaseSchema::class);
        $services->set(DatabaseEngine::class)
            ->args([service(sprintf('doctrine.dbal.%s_connection', $connection)), service(Highlighter::class)])
            ->tag(EnginePass::TAG)
        ;
        $services->set(DatabaseSchemaListener::class)
            ->args([service(DatabaseSchema::class)])
            ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema'])
        ;
    }
}
