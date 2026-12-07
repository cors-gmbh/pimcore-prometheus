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
 * A message of the scenarios: its handler (BehatMessageHandler) throws on the first $failures attempts and succeeds
 * afterwards. The subclasses differ in how the test app routes them (config/packages/test/prometheus.yaml).
 */
abstract class BehatMessage
{
    public function __construct(
        public readonly string $name,
        public readonly int $failures = 0,
    ) {
    }
}
