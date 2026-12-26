<?php

namespace Hgabka\SearchBundle\Log;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Hgabka\SearchBundle\Event\SearchLogEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One row of a term and a language: how often it was searched, and what it found last. Nothing about the visitor.
 */
readonly class DatabaseSearchLogger implements SearchLoggerInterface
{
    public const string TABLE = 'hg_search_log';

    public function __construct(
        private Connection $connection,
        private ?EventDispatcherInterface $dispatcher = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function log(string $term, string $lang, int $results): void
    {
        $event = new SearchLogEvent($this->normalize($term), $lang, $results);

        try {
            if (null !== $event->term) {
                $this->dispatcher?->dispatch($event);
            }
            if (null === $event->term || '' === $event->term) {
                return;
            }

            $now = new DateTimeImmutable();
            $this->connection->executeStatement(
                'INSERT INTO ' . self::TABLE . ' (term, lang, searches, results, first_searched_at, last_searched_at) VALUES (?, ?, 1, ?, ?, ?)'
                . ' ON DUPLICATE KEY UPDATE searches = searches + 1, results = ?, last_searched_at = ?',
                [mb_substr($event->term, 0, 191), $lang, $results, $now, $now, $results, $now],
                [2 => Types::INTEGER, 3 => Types::DATETIME_IMMUTABLE, 4 => Types::DATETIME_IMMUTABLE, 5 => Types::INTEGER, 6 => Types::DATETIME_IMMUTABLE],
            );
        } catch (Throwable $e) {
            // e.g. the migration has not run yet: the search page still answers
            $this->logger?->error('The search could not be logged.', ['exception' => $e]);
        }
    }

    /**
     * Null: not to be kept. An e-mail address or a long number (phone, account) is personal data.
     */
    private function normalize(string $term): ?string
    {
        $term = mb_strtolower(trim($term));

        return '' === $term || str_contains($term, '@') || 1 === preg_match('/\d(?:[\s\/().+-]*\d){6,}/', $term) ? null : $term;
    }
}
