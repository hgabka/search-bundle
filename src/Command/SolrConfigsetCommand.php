<?php

namespace Hgabka\SearchBundle\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Exception\LogicException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function sprintf;

/**
 * Copies the configset of the bundle, from which the Solr core is created.
 */
final class SolrConfigsetCommand extends Command
{
    private const string SOURCE = __DIR__ . '/../../solr/configset/conf';

    /**
     * @throws LogicException
     */
    public function __construct()
    {
        parent::__construct('hgabka:search:solr:configset');
    }

    /**
     * @throws InvalidArgumentException
     * @throws LogicException
     */
    protected function configure(): void
    {
        $this
            ->setDescription('Copy the Solr configset of the search bundle')
            ->addArgument('directory', InputArgument::REQUIRED, 'The directory of the configset; its "conf" gets the files')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Overwrite the files that are there')
        ;
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $target = rtrim((string) $input->getArgument('directory'), '/') . '/conf';
        if (!is_dir($target) && !@mkdir($target, 0o775, true)) {
            $io->error(sprintf('The directory "%s" cannot be created.', $target));

            return self::FAILURE;
        }

        foreach (glob(self::SOURCE . '/*') ?: [] as $file) {
            $copy = $target . '/' . basename($file);
            if (is_file($copy) && !$input->getOption('force')) {
                $io->error(sprintf('"%s" exists, use --force to overwrite it.', $copy));

                return self::FAILURE;
            }
            if (!copy($file, $copy)) {
                $io->error(sprintf('"%s" cannot be written.', $copy));

                return self::FAILURE;
            }
        }
        $io->success(sprintf('The configset is in %s', $target));

        return self::SUCCESS;
    }
}
