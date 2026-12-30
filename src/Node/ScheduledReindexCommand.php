<?php

namespace Hgabka\SearchBundle\Node;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\PagePartBundle\Entity\PagePartRef;
use Hgabka\UtilsBundle\Attribute\AsCronJob;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;

use function count;
use function sprintf;

/**
 * A scheduled page part appears or disappears without anything being saved: the pages where it happened lately are
 * indexed again. The window is longer than the time between two runs, so a missed run does no harm, and a page
 * indexed twice is the same.
 */
#[AsCommand(name: 'hgabka:search:reindex-scheduled', description: 'Reindexes the pages whose scheduled page parts changed lately')]
#[AsCronJob(schedule: '*/5 * * * *', description: 'hg_search.cron.reindex_scheduled', title: 'hg_search.cron.reindex_scheduled_title')]
final class ScheduledReindexCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly MessageBusInterface $bus)
    {
        parent::__construct();
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function configure(): void
    {
        $this->addOption('since', null, InputOption::VALUE_REQUIRED, 'Minutes to look back', '60');
    }

    /**
     * @throws InvalidArgumentException
     * @throws ExceptionInterface
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $now = new DateTimeImmutable();
        $from = $now->modify(sprintf('-%d minutes', max(1, (int) $input->getOption('since'))));

        $pages = [];
        foreach (['visibleFrom', 'visibleUntil'] as $field) {
            $rows = $this->em->createQuery(sprintf('SELECT DISTINCT r.pageEntityname AS class, r.pageId AS id FROM %s r WHERE r.%s > :from AND r.%2$s <= :now', PagePartRef::class, $field))
                ->setParameter('from', $from, Types::DATETIME_IMMUTABLE)
                ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
                ->getArrayResult();
            foreach ($rows as $row) {
                $pages[$row['class']][(int) $row['id']] = (int) $row['id'];
            }
        }

        $nodeIds = [];
        foreach ($pages as $class => $ids) {
            $found = $this->em->createQuery(sprintf('SELECT DISTINCT IDENTITY(t.node) FROM %s v INNER JOIN v.nodeTranslation t WHERE v.refEntityName = :class AND v.refId IN (:ids)', NodeVersion::class))
                ->setParameter('class', $class)
                ->setParameter('ids', array_values($ids))
                ->getSingleColumnResult();
            foreach ($found as $id) {
                $nodeIds[(int) $id] = (int) $id;
            }
        }

        foreach ($nodeIds as $id) {
            $this->bus->dispatch(new ReindexNode($id));
        }

        $output->writeln(sprintf('%d pages', count($nodeIds)));

        return self::SUCCESS;
    }
}
