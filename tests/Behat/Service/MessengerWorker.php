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

namespace CORS\Bundle\PrometheusBundle\Behat\Service;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * A messenger worker inside the Behat process: `messenger:consume` of the queue of the scenarios until it is empty, so
 * the middleware runs in a real worker (received messages, failures, retries) and writes into the storage of the
 * kernel the scenarios scrape afterwards.
 */
final class MessengerWorker
{
    public const string TRANSPORT = 'prometheus_behat';

    public function __construct(
        private KernelInterface $kernel,
        private Connection $connection,
    ) {
    }

    public function countQueuedMessages(): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM messenger_messages WHERE queue_name = ? AND delivered_at IS NULL',
            [self::TRANSPORT],
        );
    }

    public function purge(): void
    {
        $this->connection->executeStatement('DELETE FROM messenger_messages WHERE queue_name = ?', [self::TRANSPORT]);
    }

    /**
     * @return string the output of the worker
     */
    public function processQueue(): string
    {
        $application = new Application($this->kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();

        // A failed message comes back to the queue as its retry, hence the loop.
        for ($round = 0; ($count = $this->countQueuedMessages()) > 0; ++$round) {
            if ($round === 10) {
                throw new \RuntimeException(sprintf("The queue does not get empty:\n%s", $output->fetch()));
            }

            IsolatedConsole::run($application, new ArrayInput([
                'command' => 'messenger:consume',
                'receivers' => [self::TRANSPORT],
                '--limit' => $count,
                '--time-limit' => 60,
                '--no-reset' => true,
            ]), $output);
        }

        return $output->fetch();
    }
}
