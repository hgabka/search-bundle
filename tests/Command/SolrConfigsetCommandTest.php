<?php

namespace Hgabka\SearchBundle\Tests\Command;

use Symfony\Component\Console\Exception\LogicException;
use Hgabka\SearchBundle\Command\SolrConfigsetCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(SolrConfigsetCommand::class)]
final class SolrConfigsetCommandTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/' . uniqid('hg-search-', true);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/conf/*') ?: []);
        @rmdir($this->directory . '/conf');
        @rmdir($this->directory);
    }

    /**
     * @throws LogicException
     */
    public function testCopiesAndDoesNotOverwriteWithoutForce(): void
    {
        $tester = new CommandTester(new SolrConfigsetCommand());

        self::assertSame(0, $tester->execute(['directory' => $this->directory]));
        self::assertFileExists($this->directory . '/conf/schema.xml');
        self::assertFileExists($this->directory . '/conf/solrconfig.xml');
        self::assertSame(1, $tester->execute(['directory' => $this->directory]));
        self::assertSame(0, $tester->execute(['directory' => $this->directory, '--force' => true]));
    }
}
