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

namespace CORS\Bundle\PrometheusBundle\Behat\Messenger;

/**
 * Handles every BehatMessage: fails while a message has had no more attempts than its $failures, succeeds afterwards.
 * Counts the attempts per message name; the kernel, and with it this service, is booted anew for every scenario.
 */
final class BehatMessageHandler
{
    /**
     * @var array<string, int>
     */
    private array $attempts = [];

    public function __invoke(BehatMessage $message): void
    {
        $attempt = $this->attempts[$message->name] = ($this->attempts[$message->name] ?? 0) + 1;

        if ($attempt <= $message->failures) {
            throw new \RuntimeException(sprintf('Message "%s" fails on attempt %d', $message->name, $attempt));
        }
    }

    public function getAttempts(string $name): int
    {
        return $this->attempts[$name] ?? 0;
    }
}
