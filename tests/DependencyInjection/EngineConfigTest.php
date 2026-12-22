<?php

namespace Hgabka\SearchBundle\Tests\DependencyInjection;

use Symfony\Component\DependencyInjection\Exception\OutOfBoundsException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Exception;
use ArrayObject;
use Hgabka\SearchBundle\DependencyInjection\Compiler\EnginePass;
use Hgabka\SearchBundle\DependencyInjection\Compiler\EntitySourcePass;
use Hgabka\SearchBundle\Entity\EntityChangeListener;
use Hgabka\SearchBundle\Tests\Fixtures\Entity\ProductSource;
use Hgabka\SearchBundle\Engine\Meilisearch\MeilisearchEngine;
use Hgabka\SearchBundle\Engine\Database\DatabaseEngine;
use Hgabka\SearchBundle\Engine\Database\DatabaseSchemaListener;
use Hgabka\SearchBundle\Engine\Elastic\ElasticsearchEngine;
use Hgabka\SearchBundle\Engine\Elastic\OpenSearchEngine;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Engine\Solr\SolrEngine;
use Hgabka\SearchBundle\HgabkaSearchBundle;
use Hgabka\SearchBundle\Node\NodeChangeListener;
use Hgabka\SearchBundle\Node\NodeSearchSource;
use Hgabka\SearchBundle\Taxonomy\TermFacetValueResolver;
use Hgabka\SearchBundle\Tests\Fixtures\NullEngine;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\Compiler\MergeExtensionConfigurationPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(EnginePass::class)]
#[CoversClass(HgabkaSearchBundle::class)]
final class EngineConfigTest extends TestCase
{
    /**
     * @throws Exception
     */
    public function testTheChosenEngineIsTheInterface(): void
    {
        $container = $this->container(['engine' => 'null']);
        $container->register('my_engine', NullEngine::class)->setAutoconfigured(true);
        $container->register('consumer', ArrayObject::class)->addArgument([new Reference(SearchEngineInterface::class)])->setPublic(true);
        $container->compile();

        $consumer = $container->get('consumer');

        self::assertInstanceOf(ArrayObject::class, $consumer);
        self::assertInstanceOf(NullEngine::class, $consumer[0]);
    }

    /**
     * @throws LogicException
     */
    public function testAnUnknownEngineStopsTheBuild(): void
    {
        $container = $this->container(['engine' => 'unknown']);
        $container->register(NullEngine::class)->addTag(EnginePass::TAG);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('There is no search engine "unknown" (hgabka_search.engine). Registered: null.');

        $container->compile();
    }

    /**
     * @throws LogicException
     */
    public function testTwoEnginesOfTheSameNameStopTheBuild(): void
    {
        $container = $this->container(['engine' => 'null']);
        $container->register('first', NullEngine::class)->addTag(EnginePass::TAG);
        $container->register('second', NullEngine::class)->addTag(EnginePass::TAG);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Two search engines are named "null"');

        $container->compile();
    }

    /**
     * @throws ServiceNotFoundException
     *
     * @throws LogicException
     */
    public function testTheDatabaseEngineIsTheDefault(): void
    {
        $container = $this->container([]);
        $this->loadExtensions($container);

        self::assertTrue($container->hasDefinition(DatabaseEngine::class));
        self::assertTrue($container->getDefinition(DatabaseSchemaListener::class)->hasTag('doctrine.event_listener'));
    }

    /**
     * @throws LogicException
     */
    public function testAnotherEngineNeedsNoTables(): void
    {
        $container = $this->container(['engine' => 'null']);
        $this->loadExtensions($container);

        self::assertFalse($container->hasDefinition(DatabaseEngine::class));
        self::assertFalse($container->hasDefinition(DatabaseSchemaListener::class));
    }

    /**
     * @throws LogicException
     * @throws ServiceNotFoundException
     */
    public function testThePagesAreASourceWhenTheNodeBundleIsThere(): void
    {
        $container = $this->container(['node' => ['enabled' => true, 'excluded_pages' => [stdClass::class]]]);
        $this->loadExtensions($container);

        self::assertTrue($container->getDefinition(NodeSearchSource::class)->hasTag('hgabka_search.source'));
        self::assertTrue($container->getDefinition(NodeChangeListener::class)->hasTag('doctrine.event_listener'));
        self::assertTrue($container->hasDefinition(TermFacetValueResolver::class));
    }

    /**
     * @throws LogicException
     * @throws ServiceNotFoundException
     * @throws OutOfBoundsException
     */
    public function testTheSolrEngine(): void
    {
        $container = $this->container(['engine' => 'solr', 'solr' => ['core' => 'site']]);
        $this->loadExtensions($container);

        self::assertTrue($container->getDefinition(SolrEngine::class)->hasTag(EnginePass::TAG));
        self::assertSame('site', $container->getDefinition('hgabka_search.solr_client')->getArgument(1));
        self::assertFalse($container->hasDefinition(DatabaseSchemaListener::class));
    }

    /**
     * @throws LogicException
     * @throws ServiceNotFoundException
     * @throws OutOfBoundsException
     */
    public function testTheElasticsearchEngine(): void
    {
        $container = $this->container(['engine' => 'elasticsearch', 'elasticsearch' => ['index_prefix' => 'site']]);
        $this->loadExtensions($container);

        self::assertTrue($container->getDefinition(ElasticsearchEngine::class)->hasTag(EnginePass::TAG));
        self::assertSame('site', $container->getDefinition(ElasticsearchEngine::class)->getArgument(2));
        self::assertFalse($container->hasDefinition(SolrEngine::class));
    }

    /**
     * @throws LogicException
     * @throws ServiceNotFoundException
     */
    public function testTheOpenSearchEngine(): void
    {
        $container = $this->container(['engine' => 'opensearch']);
        $this->loadExtensions($container);

        self::assertTrue($container->getDefinition(OpenSearchEngine::class)->hasTag(EnginePass::TAG));
        self::assertFalse($container->hasDefinition(ElasticsearchEngine::class));
    }

    /**
     * @throws LogicException
     */
    public function testEntitiesAreWatchedOnlyWithASourceOfThem(): void
    {
        $container = $this->container([]);
        $this->loadExtensions($container);
        new EntitySourcePass()->process($container);
        self::assertFalse($container->hasDefinition(EntityChangeListener::class));

        $container = $this->container([]);
        $this->loadExtensions($container);
        $container->register(ProductSource::class)->addTag(EntitySourcePass::TAG);
        new EntitySourcePass()->process($container);
        self::assertTrue($container->hasDefinition(EntityChangeListener::class));
        self::assertCount(1, $container->findTaggedServiceIds(EntitySourcePass::SEARCH_SOURCE_TAG));
    }

    /**
     * @throws LogicException
     * @throws ServiceNotFoundException
     */
    public function testTheMeilisearchEngine(): void
    {
        $container = $this->container(['engine' => 'meilisearch']);
        $this->loadExtensions($container);

        self::assertTrue($container->getDefinition(MeilisearchEngine::class)->hasTag(EnginePass::TAG));
    }

    private function loadExtensions(ContainerBuilder $container): void
    {
        new MergeExtensionConfigurationPass()->process($container);
    }

    /**
     * @param array<string, mixed> $config
     *
     * @throws LogicException
     */
    private function container(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());

        $bundle = new HgabkaSearchBundle();
        $extension = $bundle->getContainerExtension();
        self::assertNotNull($extension);
        $container->registerExtension($extension);
        // the services of the pages need the whole application
        $container->loadFromExtension('hgabka_search', $config + ['node' => ['enabled' => false]]);
        $bundle->build($container);

        return $container;
    }
}
