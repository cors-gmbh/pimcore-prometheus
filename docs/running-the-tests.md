# Running the Tests

The bundle is tested with Behat on top of CoreShop's testing kit (`coreshop/core-shop`'s TestBundle, see CoreShop's
"Testing Kit" docs). There is one profile:

| Profile   | Features          | Needs              |
|-----------|-------------------|--------------------|
| `default` | `features/domain` | MySQL, OpenSearch  |

The bundle has no Pimcore Studio part (no widgets, no Studio API, no frontend sources) and renders no pages, so there
is no `ui_studio` and no `ui` profile, and no workflow for them. The metrics endpoint is plain HTTP: the scenarios send
their requests through the HTTP kernel of the test app inside the Behat process, which runs routing, firewalls,
listeners, the controller and the response exactly as a web server would, minus the web server itself. That is also
how the scenarios see the in-memory metrics storage the steps before them wrote to.

| Suite                                 | Feature                                                   | What it covers                                                                                                                    |
|---------------------------------------|-----------------------------------------------------------|-----------------------------------------------------------------------------------------------------------------------------------|
| `domain_prometheus_endpoint`          | `features/domain/endpoint/endpoint.feature`               | Route, status, content type, access without credentials, sorting, the namespace and `env` label, storage metrics next to the snapshot, outdated `cors_pimcore_*` gauges of the storage, isolation between scenarios |
| `domain_prometheus_collectors`        | `features/domain/collectors/collectors.feature`           | Pimcore and MySQL version, row counts per table (not per view), bundles with their Composer package and installation state, sites   |
| `domain_prometheus_custom_collectors` | `features/domain/custom_collectors/custom_collectors.feature` | The compiler pass (types, derived types, duplicates, wrong classes), project collectors, values, label escaping, metrics of the same name, invalid names |
| `domain_prometheus_messenger`         | `features/domain/messenger/messenger.feature`             | The middleware on the bundle's buses and a bus of the test app: received, failed, retried, sync and unrouted messages; bus names  |
| `domain_prometheus_storage`           | `features/domain/storage/storage.feature`                 | `StorageFactory`: rejected DSNs, a Redis DSN handed to Symfony's Redis connection                                                 |

Every response of the endpoint the scenarios read is parsed and validated against the Prometheus text format 0.0.4
(`tests/Behat/Service/Exposition.php`): a response a scraper would reject fails the scenario.

Bundle-specific steps live in `tests/Behat` (namespace `CORS\Bundle\PrometheusBundle\Behat`), suites in
`tests/Behat/Resources/config/suites`. Everything else (contexts, profiles, lanes) comes from the kit. The test app
itself is configured in `config/packages/test/prometheus.yaml` and `config/services_test.yaml`
(`config/packages/test/config.yaml` is synced from the CORS bundle template and stays as it is):

- Metrics storage: `config/services.yaml` points the dev stack at its Redis. Neither the Behat runs nor CI have a
  Redis server, so `config/services_test.yaml` (loaded after it) gives the test app the bundle's own default,
  `Prometheus\Storage\InMemory`. FriendsOfBehat boots the kernel anew for every scenario, so every scenario starts with
  an empty storage. A working Redis storage is therefore not covered; `StorageFactory` is, up to the point where it
  opens the connection.
- Custom collectors: the test app tags two collectors of its own (`tests/Behat/Resources/config/services/app.yml`),
  one with a type and one without, as a project would.
- Messenger: the test app routes the messages of the scenarios to a doctrine transport with one retry and no delay,
  which the scenarios consume with `messenger:consume` inside the Behat process (`tests/Behat/Service/MessengerWorker.php`),
  to a `sync://` transport, or nowhere. It adds the middleware to a bus of its own, `behat.prometheus-bus`; the bundle
  adds it to `messenger.bus.pimcore-core` and `coreshop.bus` itself.
- Row counts: InnoDB keeps the row counts of `information_schema.TABLES` as cached estimates, so the scenarios refresh
  them with `ANALYZE TABLE` before they scrape. Tables and views of the scenarios start with `behat_` and are dropped
  before every scenario.
- The test app registers CoreShop's `CoreShopTestBundle` only, not CoreShop's core bundle: at run time the bundle uses
  nothing of CoreShop but the registry component, and the test app needs nothing else of CoreShop but the kit. The
  Behat workflow of CI still calls `bin/console coreshop:install`, which the test environment answers with a placeholder
  command (`tests/Behat/Command/CoreShopInstallPlaceholderCommand.php`).

## Prerequisites

- `composer install` (pulls `coreshop/core-shop` in as a dev dependency, which ships the kit and its contexts;
  `coreshop/test-setup` brings Behat and the bootstrap of the Behat process).
- MySQL on `127.0.0.1:33306` (root/root) and OpenSearch on `http://127.0.0.1:19200`: the kit's defaults, the same
  servers CoreShop's own Behat setup uses. The bundle gets its own database `prometheus_behat` and index prefix
  `prometheus_behat_` (see `.testkit.env`), so it does not collide with CoreShop or other bundles on the same servers.
  Create the database once: `CREATE DATABASE prometheus_behat CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`.
- The Pimcore license variables in `.env.local` (see the README).

## Install

From the bundle root (`K` is only a shorthand):

```bash
K=vendor/bin/coreshop-testkit
$K shell bin/console assets:install --symlink
rm -rf var/cache
cp .env.local var/.env.local.bak                  # pimcore-install appends to it, see below
$K shell vendor/bin/pimcore-install --no-interaction --skip-validation \
    --install-profile 'CoreShop\Bundle\TestBundle\InstallProfile\CoreShopTestInstallProfile'
cp var/.env.local.bak .env.local
git checkout config/bundles.php config/packages/doctrine_mapping_types.yaml   # see below
$K shell bin/console pimcore:deployment:classes-rebuild --force --create-classes
$K shell bin/console generic-data-index:update:index -r
```

`$K shell` runs a command with the kit's environment (`APP_ENV=test`, database DSN, index prefix, ...).
`pimcore-install` appends `DATABASE_URL` and friends of the test database to `.env.local`, which would point the dev
stack at it, hence the copy. It also rewrites `config/bundles.php` and `config/packages/doctrine_mapping_types.yaml`,
which the checkout restores. The bundle has no installer of its own, so there is no `pimcore:bundle:install` step.

## Run

```bash
$K run features/domain               # domain profile, no web server needed
$K all 1 everything                  # every profile there is, one lane
```

The kit picks the profile from the path; do not pass `-p` to `run`. Further arguments go to Behat, e.g.
`$K run features/domain/messenger --name="sync transport"`.

Scenarios tagged `@wip` describe what the bundle should do but currently does not (each has a comment starting with
"Suspected bug"); the profile excludes them. Run them with

```bash
$K run --tags='@wip' features/domain
```

CI runs the plain Behat invocation, which works locally as well:

```bash
$K shell vendor/bin/behat --strict --no-interaction -vvv -f progress --config behat.yml.dist -p default
```

## Local overrides

The committed settings use the kit's default ports (web server 9080, chromedriver 9515). The domain profile needs
neither, but `all` checks them. If they are taken on your machine, keep the overrides in two git-ignored files instead
of changing committed ones:

`.testkit.local.env`:

```bash
. "$TESTKIT_PROJECT_DIR/.testkit.env"
TESTKIT_HTTP_PORT_BASE=9529                 # lane 1 = :9530
TESTKIT_CHROMEDRIVER_PORT=10030
TESTKIT_CHROMEDRIVER_PORT_BASE=10030
TESTKIT_BEHAT_CONFIG_BASE=behat.local.yml
```

`behat.local.yml`:

```yaml
imports:
    - behat.yml.dist
```

Then select them with an absolute path before calling the kit: `export TESTKIT_CONFIG=$PWD/.testkit.local.env`.

## CI

`.github/workflows/behat_domain.yml` calls `behat.yaml` of `cors-gmbh/shared-workflows` with the `default` profile: a
mirror of the Behat workflow of `coreshop/workflow-collection` that takes the Pimcore registration
(`PIMCORE_ENCRYPTION_SECRET`, `PIMCORE_INSTANCE_IDENTIFIER`, `PIMCORE_PRODUCT_KEY`) as the explicit secret `env_local`
and the composer credentials (`COMPOSER_AUTH`, optional here: every dependency is public) as `composer_auth`, since
`secrets: inherit` does not reach a workflow of another organization.
