<?php

declare(strict_types=1);

/*
 * CORS GmbH
 *
 * This source file is available under the MIT license
 *
 * Full copyright and license information is available in
 * LICENSE.md which is distributed with this source code.
 *
 * @copyright  Copyright (c) CORS GmbH (https://www.cors.gmbh)
 * @license    https://opensource.org/license/mit MIT
 *
 */

namespace CORS\Bundle\PrometheusBundle\Behat\Context\Setup;

use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Doctrine\DBAL\Connection;

/**
 * Tables and views of the scenarios in the test database. Their names start with "behat_"; the hook context drops them
 * before every scenario. InnoDB keeps the row counts of information_schema.TABLES as cached estimates (MySQL refreshes
 * them once a day by default), so the steps refresh them with ANALYZE TABLE, as the README says the numbers are.
 */
final class DatabaseContext implements Context
{
    public const string PREFIX = 'behat_';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Given('/^the database has the table "([^"]+)" with (\d+) rows?$/')]
    public function theDatabaseHasTheTableWithRows(string $table, int $rows): void
    {
        $this->assertScenarioName($table);
        $quoted = $this->connection->quoteIdentifier($table);

        $this->connection->executeStatement(sprintf('CREATE TABLE %s (id INT PRIMARY KEY) ENGINE=InnoDB', $quoted));

        for ($id = 1; $id <= $rows; ++$id) {
            $this->connection->insert($quoted, ['id' => $id]);
        }

        $this->analyze($table);
    }

    #[Given('/^the database has the view "([^"]+)" of the table "([^"]+)"$/')]
    public function theDatabaseHasTheViewOfTheTable(string $view, string $table): void
    {
        $this->assertScenarioName($view);

        $this->connection->executeStatement(sprintf(
            'CREATE VIEW %s AS SELECT * FROM %s',
            $this->connection->quoteIdentifier($view),
            $this->connection->quoteIdentifier($table),
        ));
    }

    #[Given('/^the row count statistics of the table "([^"]+)" are up to date$/')]
    public function theRowCountStatisticsOfTheTableAreUpToDate(string $table): void
    {
        $this->analyze($table);
    }

    private function analyze(string $table): void
    {
        $this->connection->executeQuery(sprintf('ANALYZE TABLE %s', $this->connection->quoteIdentifier($table)))->fetchAllAssociative();
    }

    private function assertScenarioName(string $name): void
    {
        if (!str_starts_with($name, self::PREFIX)) {
            throw new \InvalidArgumentException(sprintf('Tables and views of the scenarios start with "%s".', self::PREFIX));
        }
    }
}
