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

namespace CORS\Bundle\PrometheusBundle\Behat\Context\Domain;

use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use CORS\Bundle\PrometheusBundle\StorageFactory;
use Webmozart\Assert\Assert;

/**
 * StorageFactory::create(), the factory a project points the metrics storage at (README). Neither the Behat runs nor CI
 * have a Redis server: the scenarios cover which DSNs the factory accepts and that it hands an accepted one to
 * Symfony's Redis connection right away; a working Redis storage is not covered.
 */
final class StorageFactoryContext implements Context
{
    private ?\Throwable $error = null;

    private ?object $storage = null;

    #[When('a metrics storage is created for the DSN :dsn')]
    public function aMetricsStorageIsCreatedForTheDsn(string $dsn): void
    {
        try {
            $this->storage = StorageFactory::create($dsn);
        } catch (\Throwable $error) {
            $this->error = $error;
        }
    }

    #[Then("/^the storage factory rejects the DSN with the message '(.+)'$/")]
    public function theStorageFactoryRejectsTheDsnWithTheMessage(string $message): void
    {
        Assert::null($this->storage, 'The factory created a storage.');
        Assert::isInstanceOf($this->error, \InvalidArgumentException::class);
        Assert::same($this->error->getMessage(), $message);
    }

    /**
     * Without a reachable Redis server (and, depending on the PHP setup, without the redis extension or Predis) the
     * connection fails; what matters is that it fails in Symfony's Redis connection and not on the DSN check, and that
     * it fails in create() itself, as the factory opens the connection eagerly ("lazy" off).
     */
    #[Then('the storage factory accepts the DSN and fails to connect to Redis')]
    public function theStorageFactoryAcceptsTheDsnAndFailsToConnectToRedis(): void
    {
        Assert::null($this->storage, 'The factory created a storage although no Redis server is reachable.');
        Assert::isInstanceOf($this->error, \Psr\Cache\CacheException::class, sprintf(
            'Expected an error of Symfony\'s Redis connection, got %s: %s',
            null === $this->error ? 'none' : $this->error::class,
            $this->error?->getMessage() ?? '',
        ));
        Assert::notContains($this->error->getMessage(), 'Unsupported DSN');
        Assert::contains(strtolower($this->error->getMessage()), 'redis');
    }
}
