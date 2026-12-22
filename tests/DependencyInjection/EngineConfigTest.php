<?php

namespace Hgabka\SearchBundle\Tests\DependencyInjection;

use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Exception;
use ArrayObject;
use Hgabka\SearchBundle\DependencyInjection\Compiler\EnginePass;
use Hgabka\SearchBundle\Engine\Database\DatabaseEngine;
use Hgabka\SearchBundle\Engine\Database\DatabaseSchemaListener;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\HgabkaSearchBundle;
use Hgabka\SearchBundle\Tests\Fixtures\NullEngine;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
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
        $container->loadFromExtension('hgabka_search', $config);
        $bundle->build($container);

        return $container;
    }
}
