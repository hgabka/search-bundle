<?php

namespace Hgabka\SearchBundle\Engine\Database;

use Doctrine\DBAL\Types\Exception\TypesException;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Adds the tables of the engine to the schema of the project, so they are in its migrations.
 */
final readonly class DatabaseSchemaListener
{
    public function __construct(private DatabaseSchema $schema)
    {
    }

    /**
     * @throws TypesException
     */
    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        $this->schema->addTo($event->getSchema());
    }
}
