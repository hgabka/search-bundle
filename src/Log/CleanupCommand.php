<?php

namespace Hgabka\SearchBundle\Log;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\DBAL\Types\Types;
use Hgabka\UtilsBundle\Attribute\AsCronJob;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

#[AsCommand(name: 'hgabka:search:log:cleanup', description: 'Removes the old rows of the search log')]
#[AsCronJob(schedule: '30 3 * * *', description: 'hg_search.cron.log_cleanup', title: 'hg_search.cron.log_cleanup_title')]
final class CleanupCommand extends Command
{
    public function __construct(private readonly Connection $connection, private readonly int $retentionDays, private readonly int $maxEntries)
    {
        parent::__construct();
    }

    /**
     * @throws DBALException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $table = DatabaseSearchLogger::TABLE;
        $removed = (int) $this->connection->executeStatement(
            'DELETE FROM ' . $table . ' WHERE last_searched_at < ?',
            [new DateTimeImmutable('-' . $this->retentionDays . ' days')],
            [Types::DATETIME_IMMUTABLE],
        );

        // over the limit the longest forgotten ones go
        $excess = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table) - $this->maxEntries;
        if ($excess > 0) {
            $removed += (int) $this->connection->executeStatement(sprintf('DELETE FROM %s ORDER BY last_searched_at, id LIMIT %d', $table, $excess));
        }

        $output->writeln(sprintf('%d rows removed', $removed));

        return self::SUCCESS;
    }
}
