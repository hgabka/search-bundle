<?php

namespace Hgabka\SearchBundle\Tests\Command;

use RuntimeException;
use Symfony\Component\Console\Exception\LogicException;
use InvalidArgumentException;
use Hgabka\SearchBundle\Command\ReindexCommand;
use Hgabka\SearchBundle\Document\SearchDocument;
use Hgabka\SearchBundle\Engine\RebuildableEngineInterface;
use Hgabka\SearchBundle\Source\SearchSourceInterface;
use Hgabka\SearchBundle\Tests\Fixtures\CollectingEngine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ReindexCommand::class)]
final class ReindexCommandTest extends TestCase
{
    /**
     * @throws RuntimeException
     * @throws LogicException
     * @throws InvalidArgumentException
     */
    public function testTheTypesOfASourceAreClearedAndWrittenAgain(): void
    {
        $engine = new CollectingEngine();
        $tester = new CommandTester(new ReindexCommand($engine, [$this->source()]));

        self::assertSame(Command::SUCCESS, $tester->execute(['--lang' => 'hu']));
        self::assertSame(['clear page hu', 'index page:1:hu'], $engine->calls->getArrayCopy());
        self::assertStringContainsString('node: 1 documents', $tester->getDisplay());
    }

    /**
     * @throws RuntimeException
     * @throws LogicException
     * @throws InvalidArgumentException
     */
    public function testEverythingAtOnceIsRebuiltWhenTheEngineCan(): void
    {
        $engine = $this->createMock(RebuildableEngineInterface::class);
        $ids = [];
        $engine->expects(self::once())->method('rebuild')->willReturnCallback(static function (iterable $documents) use (&$ids): void {
            foreach ($documents as $document) {
                $ids[] = $document->id;
            }
        });
        $engine->expects(self::never())->method('clear');
        $tester = new CommandTester(new ReindexCommand($engine, [$this->source()]));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame(['page:1:hu'], $ids);
        self::assertStringContainsString('node: 1 documents', $tester->getDisplay());
    }

    /**
     * @throws LogicException
     * @throws InvalidArgumentException
     */
    public function testAnUnknownSourceIsRefused(): void
    {
        $engine = new CollectingEngine();
        $tester = new CommandTester(new ReindexCommand($engine, [$this->source()]));

        self::assertSame(Command::INVALID, $tester->execute(['--source' => 'shop']));
        self::assertSame([], $engine->calls->getArrayCopy());
    }

    /**
     * @throws InvalidArgumentException
     */
    private function source(): SearchSourceInterface
    {
        $source = $this->createStub(SearchSourceInterface::class);
        $source->method('getName')->willReturn('node');
        $source->method('getTypes')->willReturn(['page']);
        $source->method('getDocuments')->willReturn([new SearchDocument('page:1:hu', 'page', 'hu', 'Title')]);

        return $source;
    }
}
