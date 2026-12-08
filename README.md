[![CORS - One system. Down to the Core.](https://raw.githubusercontent.com/cors-gmbh/.github/refs/heads/main/cors-banner.jpg)](https://cors.gmbh)

CORS Prometheus Bundle
--------

Exposes Pimcore metrics at `/metrics` in the Prometheus text format, so you can scrape and alert on installed
bundle versions, sites, table sizes and Messenger throughput of a Pimcore installation.

> [!NOTE]
> Branch `2026.x` is for Pimcore 2026. For Pimcore 11 and 12 use branch `12.x`.

## Features

- Pimcore and MySQL version
- Installed bundles with version, Composer package and install state
- Pimcore sites with their domains and root document
- Row count of every database table
- Processed and failed Symfony Messenger messages per bus
- Custom metrics through tagged collector services

## Requirements

- PHP 8.4 or 8.5
- Pimcore 2026.2 or later
- `coreshop/registry` 2026.2 or later (installed as a dependency)
- Redis and PHP's `redis` extension, if you want the Messenger counters (see [Configuration](docs/01-configuration.md))

## Installation

1. Install the bundle:

   ```bash
   composer require cors/prometheus:^2026.1
   ```

2. Register the bundle in `config/bundles.php`:

   ```php
   return [
       // ...
       CORS\Bundle\PrometheusBundle\CORSPrometheusBundle::class => ['all' => true],
   ];
   ```

3. Import the route. The bundle never registers `/metrics` on its own, so the endpoint only exists in projects
   that import it:

   ```yaml
   # config/routes.yaml
   _cors_prometheus:
       resource: "@CORSPrometheusBundle/Resources/config/routing.yaml"
   ```

4. Point the metrics storage at a Redis instance shared by web and worker containers, and restrict access to
   `/metrics`. Both are described in [Configuration](docs/01-configuration.md).

## Documentation

- [Configuration](docs/01-configuration.md) – Redis storage, protecting the endpoint, Messenger buses.
- [Metrics](docs/02-metrics.md) – every exported metric with its labels.
- [Custom collectors](docs/03-custom-collectors.md) – add your own metrics.

## Development

The repository doubles as a runnable Pimcore application on **Pimcore 2026 with Studio** (the
CORS bundle template: `Kernel.php`, `bin/console`, `config/`, `dev/`, `docker-compose.yaml`
including the shared `dev-compose` stack). The bundle itself is `src/`
(`CORSPrometheusBundle::getPath()`, with `Resources/` inside); everything else at the repository
root only serves the dev harness or the CI, and `.gitattributes` keeps it out of the distributed
composer package.

```bash
docker compose up -d
docker compose exec -T php composer install
docker compose exec -T php vendor/bin/pimcore-install \
    --install-profile='App\InstallProfile\StudioInstallProfile' \
    --admin-username=admin --admin-password=admin --no-interaction
docker compose exec -T php bin/console cache:clear
```

The metrics are then served at `https://cors-pimcore-prometheus.dev.localhost/metrics`, Studio
at `https://cors-pimcore-prometheus.dev.localhost/pimcore-studio/`. The harness imports the
bundle routes in `config/routes/cors_prometheus.yaml` and stores the metrics in the dev-compose
Redis (`config/services.yaml`).

The install profile (`dev/InstallProfile/StudioInstallProfile.php`) declares the bundles and
infrastructure the harness needs (Studio backend/UI, generic data index + OpenSearch, Mercure,
Doctrine messenger transport). Connection defaults point at the dev-compose services and live
in `.env`; the Pimcore bundles are registered in `config/bundles.php`, the bundle under
development in `Kernel.php`.

Pimcore 2026 refuses to boot without a registered instance: the instance identifier
(`cors-pimcore-prometheus`) is committed in `.env`, and `PIMCORE_ENCRYPTION_SECRET` plus
`PIMCORE_PRODUCT_KEY` go into your uncommitted `.env.local`. Register the identifier at
[license.pimcore.com](https://license.pimcore.com) to obtain them; CI reads the same three
values from the repository secrets `PIMCORE_ENCRYPTION_SECRET`, `PIMCORE_INSTANCE_IDENTIFIER`
and `PIMCORE_PRODUCT_KEY` (`.github/workflows/static.yaml`, written to `.env.local` by the
shared `php-test` workflow before the kernel boots).

The files marked "ZENTRAL VERWALTETE DATEI" (`docker-compose.yaml`, `bin/console`, most of
`config/`, `.github/workflows/static.yaml`) are synced from `cors-gmbh/shared-workflows-private`;
repository-specific additions belong in `compose.override.yaml`, `config/local/` or separate files.

Static checks run the same way as in CI. This repository is public, so the shared rule set comes
from the public `coreshop/test-setup` package instead of the private `cors/dev`:

```bash
vendor/bin/ecs check src
vendor/bin/phpstan analyse
vendor/bin/psalm
```

The Behat features run on CoreShop's testing kit, see [Running the Tests](./docs/running-the-tests.md).

## License

[MIT](https://opensource.org/license/mit), see [LICENSE.md](LICENSE.md).
