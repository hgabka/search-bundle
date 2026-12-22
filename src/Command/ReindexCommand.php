<?php

namespace Hgabka\SearchBundle\Command;

use Hgabka\SearchBundle\Engine\RebuildableEngineInterface;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Source\SearchSourceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function sprintf;

#[AsCommand(name: 'hgabka:search:reindex', description: 'Rebuilds the search index')]
final class ReindexCommand extends Command
{
    /**
     * @param iterable<SearchSourceInterface> $sources
     */
    public function __construct(private readonly SearchEngineInterface $engine, private readonly iterable $sources)
    {
        parent::__construct();
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function configure(): void
    {
        $this
            ->addOption('source', null, InputOption::VALUE_REQUIRED, 'Only this source')
            ->addOption('lang', null, InputOption::VALUE_REQUIRED, 'Only this language')
        ;
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $only = $input->getOption('source');
        $lang = $input->getOption('lang');

        $sources = [];
        foreach ($this->sources as $source) {
            $sources[$source->getName()] = $source;
        }
        if (null !== $only && !isset($sources[$only])) {
            $io->error(sprintf('There is no source "%s". Registered: %s.', $only, implode(', ', array_keys($sources)) ?: 'none'));

            return self::INVALID;
        }

        $counts = [];
        $documents = static function (SearchSourceInterface $source, string $name) use ($lang, &$counts): iterable {
            $counts[$name] = 0;
            foreach ($source->getDocuments($lang) as $document) {
                ++$counts[$name];

                yield $document;
            }
        };

        // everything at once: the searches see the old content until the new one is complete
        if (null === $only && null === $lang && $this->engine instanceof RebuildableEngineInterface) {
            $this->engine->rebuild((static function () use ($sources, $documents): iterable {
                foreach ($sources as $name => $source) {
                    // yield from would repeat the keys of the sources
                    foreach ($documents($source, $name) as $document) {
                        yield $document;
                    }
                }
            })());
            foreach ($counts as $name => $count) {
                $io->writeln(sprintf('%s: %d documents', $name, $count));
            }

            return self::SUCCESS;
        }

        foreach (null === $only ? $sources : [$only => $sources[$only]] as $name => $source) {
            foreach ($source->getTypes() as $type) {
                $this->engine->clear($type, $lang);
            }

            $this->engine->index($documents($source, $name));

            $io->writeln(sprintf('%s: %d documents', $name, $counts[$name]));
        }

        return self::SUCCESS;
    }
}
