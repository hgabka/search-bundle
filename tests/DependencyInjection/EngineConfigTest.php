<?php

namespace Hgabka\SearchBundle\Tests\DependencyInjection;

use ArrayObject;
use Hgabka\SearchBundle\DependencyInjection\Compiler\EnginePass;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\HgabkaSearchBundle;
use Hgabka\SearchBundle\Tests\Fixtures\NullEngine;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(EnginePass::class)]
#[CoversClass(HgabkaSearchBundle::class)]
final class EngineConfigTest extends TestCase
{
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

    public function testAnUnknownEngineStopsTheBuild(): void
    {
        $container = $this->container([]);
        $container->register(NullEngine::class)->addTag(EnginePass::TAG);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('There is no search engine "database" (hgabka_search.engine). Registered: null.');

        $container->compile();
    }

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
     * @param array<string, mixed> $config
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
