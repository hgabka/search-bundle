<?php

namespace Hgabka\SearchBundle\Engine\Database;

use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Exception\TypesException;
use Doctrine\DBAL\Types\Types;

/**
 * The tables of the database engine. MySQL and MariaDB only (FULLTEXT).
 */
final readonly class DatabaseSchema
{
    public const string DOCUMENT_TABLE = 'hg_search_document';

    public const string FACET_TABLE = 'hg_search_facet';

    /** Compares exactly: identifiers */
    private const string EXACT = 'utf8mb4_bin';

    /** Ignores case and accents: texts */
    private const string TEXT = 'utf8mb4_unicode_ci';

    private const int LONG_TEXT = 4294967295;

    private const int TEXT_LENGTH = 65535;

    /**
     * @throws TypesException
     */
    public function addTo(Schema $schema): void
    {
        if ($schema->hasTable(self::DOCUMENT_TABLE)) {
            return;
        }

        $document = $this->table($schema, self::DOCUMENT_TABLE);
        $document->addColumn('id', Types::STRING, ['length' => 191, 'platformOptions' => $this->collation(self::EXACT)]);
        $document->addColumn('type', Types::STRING, ['length' => 64, 'platformOptions' => $this->collation(self::EXACT)]);
        $document->addColumn('lang', Types::STRING, ['length' => 16, 'platformOptions' => $this->collation(self::EXACT)]);
        $document->addColumn('title', Types::TEXT, ['length' => self::TEXT_LENGTH, 'platformOptions' => $this->collation(self::TEXT)]);
        $document->addColumn('summary', Types::TEXT, ['length' => self::TEXT_LENGTH, 'platformOptions' => $this->collation(self::TEXT)]);
        $document->addColumn('content', Types::TEXT, ['length' => self::LONG_TEXT, 'platformOptions' => $this->collation(self::TEXT)]);
        $document->addColumn('url', Types::TEXT, ['length' => self::TEXT_LENGTH, 'notnull' => false, 'platformOptions' => $this->collation(self::EXACT)]);
        $document->addColumn('published_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $document->addColumn('boost', Types::FLOAT);
        $document->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create());
        $document->addIndex(['type', 'lang'], 'idx_hg_search_type_lang');
        $document->addIndex(['lang'], 'idx_hg_search_lang');
        $document->addIndex(['title', 'summary', 'content'], 'ft_hg_search_text', ['fulltext']);

        $facet = $this->table($schema, self::FACET_TABLE);
        $facet->addColumn('document_id', Types::STRING, ['length' => 191, 'platformOptions' => $this->collation(self::EXACT)]);
        $facet->addColumn('name', Types::STRING, ['length' => 64, 'platformOptions' => $this->collation(self::EXACT)]);
        $facet->addColumn('value', Types::STRING, ['length' => 191, 'platformOptions' => $this->collation(self::EXACT)]);
        $facet->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('document_id', 'name', 'value')->create());
        $facet->addIndex(['name', 'value'], 'idx_hg_search_facet_value');
        $facet->addForeignKeyConstraint(self::DOCUMENT_TABLE, ['document_id'], ['id'], ['onDelete' => 'CASCADE'], 'fk_hg_search_facet_document');
    }

    private function table(Schema $schema, string $name): Table
    {
        $table = $schema->createTable($name);
        $table->addOption('charset', 'utf8mb4');
        $table->addOption('collation', self::TEXT);
        $table->addOption('engine', 'InnoDB');

        return $table;
    }

    /**
     * @return array<string, string>
     */
    private function collation(string $collation): array
    {
        return ['charset' => 'utf8mb4', 'collation' => $collation];
    }
}
