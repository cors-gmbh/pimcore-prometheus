# Custom collectors

Add your own gauges by registering a collector service.

## Implement a collector

Implement `CORS\Bundle\PrometheusBundle\Metrics\MetricsCollectorInterface` and return a list of `Metric` objects
from `collect()`:

```php
<?php

declare(strict_types=1);

namespace App\Metrics;

use CORS\Bundle\PrometheusBundle\Metrics\Metric;
use CORS\Bundle\PrometheusBundle\Metrics\MetricsCollectorInterface;

final class OrderMetrics implements MetricsCollectorInterface
{
    public function collect(): array
    {
        return [
            new Metric(
                'orders_open',                            // name, exported as cors_pimcore_orders_open
                ['exporter' => 'cors', 'type' => 'orders'], // labels
                'Open orders',                            // help text
                42,                                       // gauge value, defaults to 1
            ),
        ];
    }
}
```

- The name is prefixed with `cors_pimcore_` and must be a valid Prometheus metric name after that.
- The bundle adds the `env` label to every metric.
- Collectors run on every scrape, so keep them cheap.

## Register it

Tag the service with `cors.metrics_collector`:

```yaml
services:
    App\Metrics\OrderMetrics:
        tags:
            - { name: cors.metrics_collector, type: orders }
```

`type` identifies the collector and must be unique. Without it, the snake-cased short class name is used
(`order_metrics`). The built-in collectors use `pimcore`, `bundles` and `sites`.
