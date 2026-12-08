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
use Behat\Step\Then;
use Behat\Step\When;
use CORS\Bundle\PrometheusBundle\Behat\Messenger\BehatMessageHandler;
use CORS\Bundle\PrometheusBundle\Behat\Messenger\QueuedMessage;
use CORS\Bundle\PrometheusBundle\Behat\Messenger\SyncMessage;
use CORS\Bundle\PrometheusBundle\Behat\Messenger\UnroutedMessage;
use CORS\Bundle\PrometheusBundle\Behat\Service\MessengerWorker;
use Psr\Container\ContainerInterface;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Webmozart\Assert\Assert;

/**
 * Messages of the scenarios on the buses that carry the middleware: queued (doctrine transport, consumed by
 * MessengerWorker), passed through the sync:// transport, or handled without any transport. A message "that fails N
 * times" makes its handler throw on the first N attempts.
 */
final class MessengerContext implements Context
{
    /**
     * @var array<string, \Throwable>
     */
    private array $dispatchErrors = [];

    public function __construct(
        private ContainerInterface $buses,
        private MessengerWorker $worker,
        private BehatMessageHandler $handler,
    ) {
    }

    #[Given('/^the (queued|sync|unrouted) message "([^"]+)"(?: that fails (\d+) times?)? is dispatched on the bus "([^"]+)"$/')]
    public function theMessageIsDispatchedOnTheBus(string $routing, string $name, string $failures, string $bus): void
    {
        $failures = '' === $failures ? 0 : (int) $failures;
        $message = match ($routing) {
            'queued' => new QueuedMessage($name, $failures),
            'sync' => new SyncMessage($name, $failures),
            'unrouted' => new UnroutedMessage($name, $failures),
        };

        /** @var MessageBusInterface $messageBus */
        $messageBus = $this->buses->get($bus);

        try {
            $messageBus->dispatch($message);
        } catch (HandlerFailedException $exception) {
            // queued messages fail in the worker; the others fail right here, as in production
            $this->dispatchErrors[$name] = $exception;
        }
    }

    #[When('the worker consumes the queue')]
    public function theWorkerConsumesTheQueue(): void
    {
        $this->worker->processQueue();

        Assert::same($this->worker->countQueuedMessages(), 0);
    }

    #[Then('/^the handler was called (\d+) times? for the message "([^"]+)"$/')]
    public function theHandlerWasCalledForTheMessage(int $attempts, string $name): void
    {
        Assert::same($this->handler->getAttempts($name), $attempts);
    }

    #[Then('dispatching the message :name failed')]
    public function dispatchingTheMessageFailed(string $name): void
    {
        Assert::keyExists($this->dispatchErrors, $name, sprintf('Dispatching "%s" did not fail.', $name));
    }
}
