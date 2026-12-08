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
use Behat\Hook\AfterScenario;
use Behat\Step\Given;
use Doctrine\DBAL\Connection;

/**
 * Pimcore records an installed bundle (with a settings-store installer) in its settings store. A scenario that needs a
 * bundle Pimcore regards as not installed removes that record; it is written back after the scenario.
 */
final class BundleContext implements Context
{
    /**
     * @var list<array<string, mixed>>
     */
    private array $removedRecords = [];

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Given('Pimcore does not record the bundle :class as installed')]
    public function pimcoreDoesNotRecordTheBundleAsInstalled(string $class): void
    {
        $id = 'BUNDLE_INSTALLED__' . $class;
        $record = $this->connection->fetchAssociative('SELECT * FROM settings_store WHERE id = ?', [$id]);

        if (false === $record) {
            throw new \RuntimeException(sprintf('Pimcore records no installation of "%s".', $class));
        }

        $this->removedRecords[] = $record;
        $this->connection->delete('settings_store', ['id' => $id]);
    }

    #[AfterScenario]
    public function restoreInstallationRecords(): void
    {
        foreach ($this->removedRecords as $record) {
            $this->connection->insert('settings_store', $record);
        }

        $this->removedRecords = [];
    }
}
