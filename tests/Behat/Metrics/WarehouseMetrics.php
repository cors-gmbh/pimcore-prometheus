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

namespace CORS\Bundle\PrometheusBundle\Behat\Metrics;

use CORS\Bundle\PrometheusBundle\Metrics\Metric;
use CORS\Bundle\PrometheusBundle\Metrics\MetricsCollectorInterface;

/**
 * A custom collector of the test app that is tagged without a type: the registry derives it from the class name
 * ("warehouse_metrics"). Reports one fixed gauge.
 */
final class WarehouseMetrics implements MetricsCollectorInterface
{
    #[\Override]
    public function collect(): array
    {
        return [
            new Metric('warehouse_stock', ['type' => 'warehouse', 'warehouse' => 'main'], 'Items in stock', 42),
        ];
    }
}
