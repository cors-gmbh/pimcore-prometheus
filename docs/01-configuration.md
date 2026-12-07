# Configuration

The bundle has no `config/packages` options. You configure it through two service definitions and your web server.

## Storage

The storage keeps what has to outlive a request: the Messenger counters, which the worker processes write. The
bundle defaults to `Prometheus\Storage\InMemory`, which loses them with every process. Point the storage at a Redis
instance that web and worker containers share:

```yaml
# config/services.yaml
services:
    Prometheus\Storage\Adapter:
        factory: [ 'CORS\Bundle\PrometheusBundle\StorageFactory', 'create' ]
        arguments:
            $dsn: 'redis://redis:6379'
```

- `StorageFactory` accepts `redis:` DSNs only, in the format of Symfony's `RedisAdapter`
  (for example `redis://redis:6379?auth=password`). Any other DSN throws.
- It needs PHP's `redis` extension; Predis is not supported.
- All keys are prefixed with `prom_`.

The collector metrics (bundles, sites, tables, versions) never go into the storage. They are collected anew on every
scrape, so a bundle update or a dropped table leaves no outdated series behind. `cors_pimcore_*` gauges that earlier
versions of the bundle wrote into Redis are filtered out of the response.

## Protecting the endpoint

`/metrics` has no authentication of its own. Make sure it is not reachable from the public, for example in nginx:

```nginx
location ~* /metrics {
    deny all;
    return 403;
}
```

Or require a key that your Prometheus scraper sends along:

```php
<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

final class MetricsListener implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => 'request',
        ];
    }

    public function request(RequestEvent $event): void
    {
        if ('cors_prometheus' !== $event->getRequest()->attributes->get('_route')) {
            return;
        }

        if ($event->getRequest()->query->get('apiKey') !== 'your-super-secret-key') {
            throw new NotFoundHttpException();
        }
    }
}
```

## Messenger buses

`PrometheusMiddleware` counts the messages received from a transport (see [Metrics](02-metrics.md#messenger)). The bundle
adds it to the buses `messenger.bus.pimcore-core` and `coreshop.bus`. For any other bus, add it in your Messenger
configuration:

```yaml
framework:
    messenger:
        buses:
            app.bus:   # your bus
                middleware:
                    - 'CORS\Bundle\PrometheusBundle\Messenger\PrometheusMiddleware'
```
