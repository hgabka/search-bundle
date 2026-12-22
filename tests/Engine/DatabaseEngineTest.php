<?php

namespace Hgabka\SearchBundle\Tests\Engine;

use Doctrine\DBAL\Types\Exception\TypesException;
use Doctrine\DBAL\Schema\Exception\InvalidState;
use Doctrine\DBAL\Exception\MalformedDsnException;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Hgabka\SearchBundle\Engine\Database\DatabaseEngine;
use Hgabka\SearchBundle\Engine\Database\DatabaseSchema;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Highlight\Highlighter;
use Hgabka\SearchBundle\Tests\Contract\SearchEngineContractTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Needs a MySQL or MariaDB database, its tables are dropped and created:
 * SEARCH_TEST_DATABASE_URL=pdo-mysql://user:password@host:3306/database
 */
#[CoversClass(DatabaseEngine::class)]
#[CoversClass(DatabaseSchema::class)]
final class DatabaseEngineTest extends SearchEngineContractTestCase
{
    private Connection $connection;

    /**
     * @throws DBALException
     * @throws InvalidState
     */
    public function testTheSchemaNeedsNoFurtherMigration(): void
    {
        $manager = $this->connection->createSchemaManager();
        $comparator = $manager->createComparator();

        foreach ($this->schema()->getTables() as $table) {
            $name = $table->getObjectName()->toString();
            $diff = $comparator->compareTables($manager->introspectTableByUnquotedName($name), $table);

            self::assertSame([], $this->connection->getDatabasePlatform()->getAlterTableSQL($diff), $name);
        }
    }

    /**
     * @throws DBALException
     * @throws MalformedDsnException
     */
    protected function createEngine(): SearchEngineInterface
    {
        $url = getenv('SEARCH_TEST_DATABASE_URL');
        if (false === $url || '' === $url) {
            self::markTestSkipped('SEARCH_TEST_DATABASE_URL is not set.');
        }

        $this->connection = DriverManager::getConnection(new DsnParser()->parse($url) + ['charset' => 'utf8mb4']);
        $this->connection->executeStatement('DROP TABLE IF EXISTS ' . DatabaseSchema::FACET_TABLE);
        $this->connection->executeStatement('DROP TABLE IF EXISTS ' . DatabaseSchema::DOCUMENT_TABLE);
        foreach ($this->schema()->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        return new DatabaseEngine($this->connection, new Highlighter());
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->close();
        }
    }

    /**
     * @throws TypesException
     */
    private function schema(): Schema
    {
        $schema = new Schema();
        new DatabaseSchema()->addTo($schema);

        return $schema;
    }
}
