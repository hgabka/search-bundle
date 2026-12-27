<?php

namespace Hgabka\SearchBundle;

use Elastic\Elasticsearch\Client as ElasticsearchClient;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\PagePartBundle\Api\PagePartSerializer;
use Hgabka\SearchBundle\Admin\SearchLogAdmin;
use Hgabka\SearchBundle\Api\SearchApiDescription;
use Hgabka\SearchBundle\Command\ReindexCommand;
use Hgabka\SearchBundle\Command\SolrConfigsetCommand;
use Hgabka\SearchBundle\Controller\SearchApiController;
use Hgabka\SearchBundle\Controller\SearchPageController;
use Hgabka\SearchBundle\DependencyInjection\Compiler\EnginePass;
use Hgabka\SearchBundle\DependencyInjection\Compiler\EntitySourcePass;
use Hgabka\SearchBundle\Document\SearchDocument;
use Hgabka\SearchBundle\Engine\Database\DatabaseEngine;
use Hgabka\SearchBundle\Engine\Database\DatabaseSchema;
use Hgabka\SearchBundle\Engine\Database\DatabaseSchemaListener;
use Hgabka\SearchBundle\Engine\Elastic\ElasticsearchClientFactory;
use Hgabka\SearchBundle\Engine\Elastic\ElasticsearchEngine;
use Hgabka\SearchBundle\Engine\Elastic\OpenSearchClientFactory;
use Hgabka\SearchBundle\Engine\Elastic\OpenSearchEngine;
use Hgabka\SearchBundle\Engine\Meilisearch\MeilisearchClientFactory;
use Hgabka\SearchBundle\Engine\Meilisearch\MeilisearchEngine;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Engine\Solr\SolrClientFactory;
use Hgabka\SearchBundle\Engine\Solr\SolrEngine;
use Hgabka\SearchBundle\Entity\EntityChangeListener;
use Hgabka\SearchBundle\Entity\EntityIndexQueue;
use Hgabka\SearchBundle\Entity\EntitySourceInterface;
use Hgabka\SearchBundle\Entity\ReindexEntity;
use Hgabka\SearchBundle\Entity\ReindexEntityHandler;
use Hgabka\SearchBundle\Entity\SearchLog;
use Hgabka\SearchBundle\Extraction\ContentExtractor;
use Hgabka\SearchBundle\Extraction\FacetValueResolverInterface;
use Hgabka\SearchBundle\Extraction\HtmlToText;
use Hgabka\SearchBundle\Extraction\SearchMetadataProvider;
use Hgabka\SearchBundle\Frontend\FacetLabelResolverInterface;
use Hgabka\SearchBundle\Frontend\SearchFacets;
use Hgabka\SearchBundle\Frontend\SearchService;
use Hgabka\SearchBundle\Frontend\SearchServiceInterface;
use Hgabka\SearchBundle\Highlight\Highlighter;
use Hgabka\SearchBundle\Log\CleanupCommand;
use Hgabka\SearchBundle\Log\DatabaseSearchLogger;
use Hgabka\SearchBundle\Log\SearchLoggerInterface;
use Hgabka\SearchBundle\Node\NodeChangeListener;
use Hgabka\SearchBundle\Node\NodeDocumentBuilder;
use Hgabka\SearchBundle\Node\NodeIndexQueue;
use Hgabka\SearchBundle\Node\NodeSearchSource;
use Hgabka\SearchBundle\Node\ReindexNode;
use Hgabka\SearchBundle\Node\ReindexNodeHandler;
use Hgabka\SearchBundle\Node\ScheduledReindexCommand;
use Hgabka\SearchBundle\Source\SearchSourceInterface;
use Hgabka\SearchBundle\Suggest\SuggesterInterface;
use Hgabka\SearchBundle\Suggest\TitleSuggester;
use Hgabka\SearchBundle\Taxonomy\TermFacetLabelResolver;
use Hgabka\SearchBundle\Taxonomy\TermFacetValueResolver;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use InvalidArgumentException;
use LogicException;
use Meilisearch\Client as MeilisearchClient;
use OpenSearch\Client as OpenSearchClient;
use RuntimeException;
use Solarium\Client;
use Sonata\DoctrineORMAdminBundle\Filter\CallbackFilter;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function sprintf;
use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

class HgabkaSearchBundle extends AbstractBundle
{
    protected string $extensionAlias = 'hgabka_search';

    /**
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('engine')
                    ->info('The name of the search engine; fixed at the build of the container (no env variable)')
                    ->defaultValue('database')
                    ->cannotBeEmpty()
                ->end()
                ->arrayNode('node')
                    ->info('The pages of the node bundle as a source (only when it is installed)')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultTrue()->end()
                        ->scalarNode('type')
                            ->info('The type of the documents of the pages')
                            ->defaultValue('page')
                            ->cannotBeEmpty()
                        ->end()
                        ->arrayNode('facets')
                            ->info('The filters of the search page: facet name => its label, and the taxonomy of its terms')
                            ->useAttributeAsKey('name')
                            ->normalizeKeys(false)
                            ->arrayPrototype()
                                ->children()
                                    ->scalarNode('label')->info('A translation key or the text itself; the name of the facet by default')->defaultNull()->end()
                                    ->scalarNode('taxonomy')->defaultNull()->end()
                                ->end()
                            ->end()
                            ->validate()
                                ->ifTrue(static function (array $facets): bool {
                                    foreach (array_keys($facets) as $name) {
                                        // "q" and "page" are the query string of the search itself
                                        if (1 !== preg_match(SearchDocument::NAME_PATTERN, (string) $name) || 'q' === $name || 'page' === $name) {
                                            return true;
                                        }
                                    }

                                    return false;
                                })
                                ->thenInvalid('Invalid facet name in %s: lowercase letters, digits and "_", not "q" or "page".')
                            ->end()
                        ->end()
                        ->integerNode('page_size')
                            ->info('The number of hits on a page of the search page')
                            ->defaultValue(10)
                            ->min(1)
                            ->max(200)
                        ->end()
                        ->integerNode('suggestions')
                            ->info('The number of suggestions of the search field of the search page; 0: none')
                            ->defaultValue(6)
                            ->min(0)
                            ->max(20)
                        ->end()
                        ->arrayNode('excluded_pages')
                            ->info('Page classes that are not searched')
                            ->scalarPrototype()->end()
                            ->defaultValue([])
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('log')
                    ->info('What the visitors search, with an admin list; needs a migration (MySQL, MariaDB)')
                    ->canBeEnabled()
                    ->children()
                        ->integerNode('retention_days')->info('A term not searched for this long is removed')->defaultValue(180)->min(1)->end()
                        ->integerNode('max_entries')->defaultValue(10000)->min(1)->end()
                        ->scalarNode('connection')->info('The name of the Doctrine connection')->defaultValue('default')->cannotBeEmpty()->end()
                        ->scalarNode('admin_group')->info('The group of the admin menu')->defaultValue('hg_search.group')->cannotBeEmpty()->end()
                    ->end()
                ->end()
                ->arrayNode('solr')
                    ->info('The settings of the "solr" engine (Solr 9, solarium/solarium)')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('dsn')
                            ->info('E.g. "http://user:password@localhost:8983"; may be an env variable')
                            ->defaultValue('http://localhost:8983')
                            ->cannotBeEmpty()
                        ->end()
                        ->scalarNode('core')->defaultValue('hgabka_search')->cannotBeEmpty()->end()
                        ->integerNode('timeout')->info('Seconds')->defaultValue(5)->min(1)->end()
                    ->end()
                ->end()
                ->arrayNode('elasticsearch')
                    ->info('The settings of the "elasticsearch" engine (Elasticsearch 9)')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('dsn')
                            ->info('E.g. "https://user:password@localhost:9200"; may be an env variable')
                            ->defaultValue('http://localhost:9200')
                            ->cannotBeEmpty()
                        ->end()
                        ->scalarNode('api_key')->info('Instead of a user and password')->defaultNull()->end()
                        ->scalarNode('index_prefix')->defaultValue('hgabka_search')->cannotBeEmpty()->end()
                        ->integerNode('timeout')->info('Seconds')->defaultValue(5)->min(1)->end()
                    ->end()
                ->end()
                ->arrayNode('opensearch')
                    ->info('The settings of the "opensearch" engine')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('dsn')
                            ->info('E.g. "https://user:password@localhost:9200"; may be an env variable')
                            ->defaultValue('http://localhost:9200')
                            ->cannotBeEmpty()
                        ->end()
                        ->scalarNode('index_prefix')->defaultValue('hgabka_search')->cannotBeEmpty()->end()
                        ->integerNode('timeout')->info('Seconds')->defaultValue(5)->min(1)->end()
                    ->end()
                ->end()
                ->arrayNode('meilisearch')
                    ->info('The settings of the "meilisearch" engine')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('dsn')->info('May be an env variable')->defaultValue('http://localhost:7700')->cannotBeEmpty()->end()
                        ->scalarNode('api_key')->defaultNull()->end()
                        ->scalarNode('index')->defaultValue('hgabka_search')->cannotBeEmpty()->end()
                        ->booleanNode('typo_tolerance')->defaultTrue()->end()
                        ->integerNode('max_hits')->info('The most matches of a search')->defaultValue(1000)->min(1)->end()
                        ->integerNode('timeout')->info('Seconds')->defaultValue(5)->min(1)->end()
                    ->end()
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
     *
     * @throws LogicException
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()->set('hgabka_search.engine', $config['engine']);

        $builder->registerForAutoconfiguration(SearchEngineInterface::class)->addTag(EnginePass::TAG);

        $this->loadExtraction($container, $builder);

        $this->loadSources($container, $builder);
        $this->loadEntitySources($container, $builder);
        $services = $container->services();
        $services->set(SearchService::class)->args([service(SearchEngineInterface::class), service('event_dispatcher')->nullOnInvalid()]);
        $services->alias(SearchServiceInterface::class, SearchService::class);
        $services->set(TitleSuggester::class)->args([service(SearchServiceInterface::class), service('event_dispatcher')->nullOnInvalid()]);
        $services->alias(SuggesterInterface::class, TitleSuggester::class);
        $services->set(SearchApiController::class)
            ->args([
                service(SearchServiceInterface::class),
                service(HgabkaUtils::class)->nullOnInvalid(),
                $config['node']['enabled'] && class_exists(NodeTranslation::class) ? service(SearchFacets::class) : inline_service(SearchFacets::class),
                service(SuggesterInterface::class),
                $config['node']['page_size'],
                $config['node']['suggestions'],
                service(SearchLoggerInterface::class)->nullOnInvalid(),
                service('logger')->nullOnInvalid(),
            ])
            ->tag('controller.service_arguments')
        ;
        // the endpoints in the OpenAPI description of the node bundle (8.23)
        if (interface_exists('Hgabka\\NodeBundle\\Api\\OpenApi\\OpenApiProviderInterface')) {
            $services->set(SearchApiDescription::class)->tag('hgabka_node.openapi_provider');
        }
        if ($config['log']['enabled']) {
            $this->loadLog($config['log'], $container);
        }
        // the classes of the other bundles are only there when they are installed
        if ($config['node']['enabled'] && class_exists(NodeTranslation::class)) {
            $this->loadNodeSource($config['node'], $container);
        }
        if (class_exists(Term::class)) {
            $container->services()->set(TermFacetValueResolver::class)->tag('hgabka_search.facet_value_resolver');
            $container->services()->set(TermFacetLabelResolver::class)
                ->args([service('doctrine.orm.entity_manager')])
                ->tag('hgabka_search.facet_label_resolver')
            ;
        }

        $container->services()->set(SolrConfigsetCommand::class)->tag('console.command');

        // only the chosen engine is there: the others would ask for their clients, this one for its tables
        if (DatabaseEngine::getName() === $config['engine']) {
            $this->loadDatabaseEngine($config['database']['connection'], $container);
        }
        if (SolrEngine::getName() === $config['engine']) {
            $this->loadSolrEngine($config['solr'], $container);
        }
        if (ElasticsearchEngine::getName() === $config['engine']) {
            $this->loadElasticsearchEngine($config['elasticsearch'], $container);
        }
        if (OpenSearchEngine::getName() === $config['engine']) {
            $this->loadOpenSearchEngine($config['opensearch'], $container);
        }
        if (MeilisearchEngine::getName() === $config['engine']) {
            $this->loadMeilisearchEngine($config['meilisearch'], $container);
        }
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // the table of the log is only in the migrations of who turned it on
        $enabled = false;
        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            $log = $config['log'] ?? null;
            $enabled = match (true) {
                is_array($log) => $log['enabled'] ?? true,
                null === $log => array_key_exists('log', $config) ? true : $enabled,
                default => (bool) $log,
            };
        }
        if ($enabled) {
            $container->extension('doctrine', [
                'orm' => [
                    'mappings' => [
                        'HgabkaSearchBundle' => [
                            'type' => 'attribute',
                            'is_bundle' => false,
                            'dir' => __DIR__ . '/Entity',
                            'prefix' => 'Hgabka\SearchBundle\Entity',
                        ],
                    ],
                ],
            ]);
        }
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new EnginePass());
        // before the pass of Messenger (priority 0): that one collects the handlers, a removed one must not be there
        $container->addCompilerPass(new EntitySourcePass(), priority: 10);
    }

    /**
     * @param array{retention_days: int, max_entries: int, connection: string, admin_group: string} $config
     */
    private function loadLog(array $config, ContainerConfigurator $container): void
    {
        $services = $container->services();
        $connection = service(sprintf('doctrine.dbal.%s_connection', $config['connection']));

        $services->set(DatabaseSearchLogger::class)
            ->args([$connection, service('event_dispatcher')->nullOnInvalid(), service('logger')->nullOnInvalid()])
        ;
        $services->alias(SearchLoggerInterface::class, DatabaseSearchLogger::class);
        $services->set(CleanupCommand::class)
            ->args([$connection, $config['retention_days'], $config['max_entries']])
            ->tag('console.command', ['command' => 'hgabka:search:log:cleanup'])
        ;
        // not $builder->hasExtension(): an extension is loaded into a container of its own
        if (class_exists(CallbackFilter::class)) {
            $services->set('hgabka_search.admin.log', SearchLogAdmin::class)
                ->public()
                ->tag('sonata.admin', [
                    'model_class' => SearchLog::class,
                    'manager_type' => 'orm',
                    'group' => $config['admin_group'],
                    'label' => 'log.admin',
                    'translation_domain' => 'hgabka_search',
                    // the title and the breadcrumb: "breadcrumb.link_search_log_list"
                    'label_translator_strategy' => 'sonata.admin.label.strategy.underscore',
                    'icon' => '<i class="fa fa-search"></i>',
                ])
            ;
        }
    }

    private function loadExtraction(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->registerForAutoconfiguration(FacetLabelResolverInterface::class)->addTag('hgabka_search.facet_label_resolver');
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

    private function loadSources(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->registerForAutoconfiguration(SearchSourceInterface::class)->addTag('hgabka_search.source');

        $container->services()
            ->set(ReindexCommand::class)
            ->args([service(SearchEngineInterface::class), tagged_iterator('hgabka_search.source')])
            ->tag('console.command')
        ;
    }

    /**
     * Removed by EntitySourcePass when the project has no source of entities.
     */
    private function loadEntitySources(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->registerForAutoconfiguration(EntitySourceInterface::class)->addTag(EntitySourcePass::TAG);

        $services = $container->services();

        $services->set(EntityIndexQueue::class)
            ->args([service('messenger.default_bus'), service('logger')->nullOnInvalid()])
            ->tag('kernel.event_subscriber')
        ;
        $services->set(EntityChangeListener::class)
            ->args([tagged_iterator(EntitySourcePass::SEARCH_SOURCE_TAG), service(EntityIndexQueue::class)])
            ->tag('doctrine.event_listener', ['event' => 'onFlush'])
        ;
        $services->set(ReindexEntityHandler::class)
            ->args([tagged_iterator(EntitySourcePass::SEARCH_SOURCE_TAG), service(SearchEngineInterface::class)])
            ->tag('messenger.message_handler', ['handles' => ReindexEntity::class])
        ;
    }

    /**
     * @param array{type: string, page_size: int, suggestions: int, excluded_pages: list<class-string>, facets: array<string, array{label: null|string, taxonomy: null|string}>} $config
     */
    private function loadNodeSource(array $config, ContainerConfigurator $container): void
    {
        $services = $container->services();

        $services->set(SearchFacets::class)->args([$config['facets'], tagged_iterator('hgabka_search.facet_label_resolver')]);
        $services->set(SearchPageController::class)
            ->args([
                service(SearchServiceInterface::class),
                $config['page_size'],
                service('logger')->nullOnInvalid(),
                service(SearchFacets::class),
                service(SuggesterInterface::class),
                $config['suggestions'],
                service(SearchLoggerInterface::class)->nullOnInvalid(),
            ])
            ->tag('controller.service_arguments')
        ;
        $services->set(NodeDocumentBuilder::class)
            ->args([
                service('doctrine.orm.entity_manager'),
                service(ContentExtractor::class),
                service(PagePartSerializer::class),
                service(HgabkaUtils::class),
                service('router'),
                service('request_stack'),
                service('router.request_context'),
                service('security.access.decision_manager')->nullOnInvalid(),
                $config['type'],
                $config['excluded_pages'],
                service('event_dispatcher')->nullOnInvalid(),
            ])
        ;
        $services->set(NodeSearchSource::class)
            ->args([service('doctrine.orm.entity_manager'), service(NodeDocumentBuilder::class), service('logger')->nullOnInvalid()])
            ->tag('hgabka_search.source')
        ;
        $services->set(ReindexNodeHandler::class)
            ->args([service('doctrine.orm.entity_manager'), service(NodeDocumentBuilder::class), service(SearchEngineInterface::class)])
            ->tag('messenger.message_handler', ['handles' => ReindexNode::class])
        ;
        $services->set(NodeIndexQueue::class)
            ->args([service('messenger.default_bus'), service('logger')->nullOnInvalid()])
            ->tag('kernel.event_subscriber')
        ;
        $services->set(ScheduledReindexCommand::class)
            ->args([service('doctrine.orm.entity_manager'), service('messenger.default_bus')])
            ->tag('console.command', ['command' => 'hgabka:search:reindex-scheduled'])
        ;
        $services->set(NodeChangeListener::class)
            ->args([service(NodeIndexQueue::class)])
            ->tag('doctrine.event_listener', ['event' => 'onFlush'])
        ;
    }

    /**
     * @param array{dsn: string, core: string, timeout: int} $config
     *
     * @throws LogicException
     */
    private function loadSolrEngine(array $config, ContainerConfigurator $container): void
    {
        if (!class_exists(Client::class)) {
            throw new LogicException('The "solr" search engine needs the client: composer require solarium/solarium');
        }

        $services = $container->services();

        $services->set(Highlighter::class);
        $services->set('hgabka_search.solr_client', Client::class)
            ->factory([SolrClientFactory::class, 'create'])
            ->args([$config['dsn'], $config['core'], $config['timeout']])
        ;
        $services->set(SolrEngine::class)
            ->args([service('hgabka_search.solr_client'), service(Highlighter::class)])
            ->tag(EnginePass::TAG)
        ;
    }

    /**
     * @param array{dsn: string, api_key: null|string, index_prefix: string, timeout: int} $config
     *
     * @throws LogicException
     */
    private function loadElasticsearchEngine(array $config, ContainerConfigurator $container): void
    {
        if (!class_exists(ElasticsearchClient::class) || !class_exists(Psr18Client::class)) {
            throw new LogicException('The "elasticsearch" search engine needs: composer require elasticsearch/elasticsearch symfony/http-client');
        }

        $services = $container->services();

        $services->set(Highlighter::class);
        $services->set('hgabka_search.elasticsearch_client', ElasticsearchClient::class)
            ->factory([ElasticsearchClientFactory::class, 'create'])
            ->args([$config['dsn'], $config['api_key'], $config['timeout']])
        ;
        $services->set(ElasticsearchEngine::class)
            ->args([service('hgabka_search.elasticsearch_client'), service(Highlighter::class), $config['index_prefix']])
            ->tag(EnginePass::TAG)
        ;
    }

    /**
     * @param array{dsn: string, index_prefix: string, timeout: int} $config
     *
     * @throws LogicException
     */
    private function loadOpenSearchEngine(array $config, ContainerConfigurator $container): void
    {
        if (!class_exists(OpenSearchClient::class) || !class_exists(Psr18Client::class)) {
            throw new LogicException('The "opensearch" search engine needs: composer require opensearch-project/opensearch-php symfony/http-client');
        }

        $services = $container->services();

        $services->set(Highlighter::class);
        $services->set('hgabka_search.opensearch_client', OpenSearchClient::class)
            ->factory([OpenSearchClientFactory::class, 'create'])
            ->args([$config['dsn'], $config['timeout']])
        ;
        $services->set(OpenSearchEngine::class)
            ->args([service('hgabka_search.opensearch_client'), service(Highlighter::class), $config['index_prefix']])
            ->tag(EnginePass::TAG)
        ;
    }

    /**
     * @param array{dsn: string, api_key: null|string, index: string, typo_tolerance: bool, max_hits: int, timeout: int} $config
     *
     * @throws LogicException
     */
    private function loadMeilisearchEngine(array $config, ContainerConfigurator $container): void
    {
        if (!class_exists(MeilisearchClient::class) || !class_exists(Psr18Client::class)) {
            throw new LogicException('The "meilisearch" search engine needs: composer require meilisearch/meilisearch-php symfony/http-client');
        }

        $services = $container->services();

        $services->set(Highlighter::class);
        $services->set('hgabka_search.meilisearch_client', MeilisearchClient::class)
            ->factory([MeilisearchClientFactory::class, 'create'])
            ->args([$config['dsn'], $config['api_key'], $config['timeout']])
        ;
        $services->set(MeilisearchEngine::class)
            ->args([service('hgabka_search.meilisearch_client'), service(Highlighter::class), $config['index'], $config['typo_tolerance'], $config['max_hits']])
            ->tag(EnginePass::TAG)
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
