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
 * A custom collector of the test app (tag cors.metrics_collector, type "scenario"): reports the metrics a scenario
 * hands it. Empty at the start of every scenario, as the kernel is booted anew.
 */
final class ScenarioMetricsCollector implements MetricsCollectorInterface
{
    /**
     * @var list<Metric>
     */
    private array $metrics = [];

    public function report(Metric $metric): void
    {
        $this->metrics[] = $metric;
    }

    #[\Override]
    public function collect(): array
    {
        return $this->metrics;
    }
}
