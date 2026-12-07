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

namespace CORS\Bundle\PrometheusBundle\Behat\Context\Hook;

use Behat\Behat\Context\Context;
use Behat\Hook\BeforeScenario;
use CORS\Bundle\PrometheusBundle\Behat\Context\Setup\DatabaseContext;
use CORS\Bundle\PrometheusBundle\Behat\Service\MessengerWorker;
use Doctrine\DBAL\Connection;

/**
 * Every scenario starts with an empty queue and without the tables and views of earlier scenarios. The metrics
 * storage needs no purge: FriendsOfBehat boots the kernel anew for every scenario, and with it the in-memory storage
 * of the test app (config/services_test.yaml), the custom collector and the message handler. The storage is not
 * wiped here on purpose: the collector registry writes its default gauge "php_info" when it is created, which happens
 * before the hooks run. Sites, documents and objects are purged by the kit's hooks.
 */
final class PrometheusContext implements Context
{
    public function __construct(
        private MessengerWorker $worker,
        private Connection $connection,
    ) {
    }

    #[BeforeScenario]
    public function purgeQueue(): void
    {
        $this->worker->purge();
    }

    #[BeforeScenario]
    public function dropTablesAndViews(): void
    {
        $objects = $this->connection->fetchAllAssociative(
            'SELECT TABLE_NAME AS name, TABLE_TYPE AS type FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE ?',
            [$this->connection->getDatabase(), DatabaseContext::PREFIX . '%'],
        );

        // views first, they depend on the tables
        usort($objects, static fn (array $a, array $b): int => ('VIEW' === $b['type']) <=> ('VIEW' === $a['type']));

        foreach ($objects as $object) {
            $this->connection->executeStatement(sprintf(
                'DROP %s %s',
                'VIEW' === $object['type'] ? 'VIEW' : 'TABLE',
                $this->connection->quoteIdentifier((string) $object['name']),
            ));
        }
    }
}
