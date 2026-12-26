<?php

namespace Hgabka\SearchBundle\Tests\DependencyInjection;

use Hgabka\SearchBundle\HgabkaSearchBundle;
use Hgabka\SearchBundle\Log\CleanupCommand;
use Hgabka\SearchBundle\Log\SearchLoggerInterface;
use Hgabka\SearchBundle\Node\ScheduledReindexCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

#[CoversClass(HgabkaSearchBundle::class)]
final class LogConfigTest extends TestCase
{
    public function testTheLogIsOffByDefault(): void
    {
        $container = $this->load([]);

        self::assertFalse($container->has(SearchLoggerInterface::class));
        self::assertFalse($container->hasDefinition('hgabka_search.admin.log'));
    }

    public function testTheLogHasItsAdminAndCommands(): void
    {
        $container = $this->load(['log' => ['enabled' => true]]);

        self::assertTrue($container->has(SearchLoggerInterface::class));
        self::assertTrue($container->hasDefinition('hgabka_search.admin.log'));
        // the cron bundle reads the name of a job from the tag
        foreach ([CleanupCommand::class => 'hgabka:search:log:cleanup', ScheduledReindexCommand::class => 'hgabka:search:reindex-scheduled'] as $class => $name) {
            self::assertSame($name, $container->getDefinition($class)->getTag('console.command')[0]['command'] ?? null);
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        $extension = new HgabkaSearchBundle()->getContainerExtension();
        $extension?->load([$config], $container);

        return $container;
    }
}
