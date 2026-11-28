<?php

declare(strict_types=1);

namespace App\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\PostgreSQLSchemaManager;
use Doctrine\DBAL\Schema\SchemaManagerFactory;

final class PostgresSchemaManagerFactory implements SchemaManagerFactory
{
    public function createSchemaManager(Connection $connection): AbstractSchemaManager
    {
        return new class($connection, $connection->getDatabasePlatform()) extends PostgreSQLSchemaManager {
            protected function _getPortableTableIndexesList(array $rows, string $tableName): array
            {
                // The migration owns this exclusion constraint and its backing index.
                $rows = array_filter($rows, static fn (array $row): bool => $row['relname'] !== 'vehicle_booking_no_overlap');

                return parent::_getPortableTableIndexesList($rows, $tableName);
            }
        };
    }
}
