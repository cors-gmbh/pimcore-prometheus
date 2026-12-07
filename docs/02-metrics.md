# Metrics

`/metrics` returns the collector gauges, taken fresh on every request, plus the Messenger counters from the storage.

## Gauges

All gauges are prefixed with `cors_pimcore_` and carry the labels `env` (kernel environment), `exporter` (always
`cors`) and `type`, plus the labels listed below. The value is `1` unless stated otherwise.

| Metric | `type` | Further labels | Value |
| --- | --- | --- | --- |
| `cors_pimcore_pimcore_version` | `pimcore_version` | `version` | 1 |
| `cors_pimcore_mysql_version` | `pimcore_mysql_version` | `version` (result of `SELECT VERSION()`) | 1 |
| `cors_pimcore_table_<table>` | `pimcore_tables` | – | row count |
| `cors_pimcore_bundle_<bundle>` | `pimcore_bundle` | `name`, `version`, `description`, `class`, `short_name`, `installed`, `can_be_installed`, `can_be_uninstalled`, `can_be_updated`, `composer_package`, `composer_version` | 1 |
| `cors_pimcore_site_<main_domain>` | `pimcore_site` | `main_domain`, `domains`, `redirect_to_main_domain`, `root_document` | 1 |

- `<table>`: one gauge per table of the Pimcore database. Row counts come from `information_schema.TABLES` and are
  estimates for InnoDB tables.
- `<bundle>`: one gauge per active Pimcore bundle, the bundle name in snake case (`CORSPrometheusBundle` becomes
  `cors_prometheus_bundle`). `composer_package` is the package the bundle class is installed from; `version` is its
  pretty version, `composer_version` the normalized one.
- `<main_domain>`: one gauge per site, the main domain in snake case with dots and dashes replaced by underscores.
  `root_document` is the key of the site's root document.

If two collectors return a metric of the same name, the first one wins.

## Messenger

`PrometheusMiddleware` counts each message once when it is received from a transport: consumed by a worker, or
handled through a `sync://` transport. Messages that are not routed to any transport are not counted.

| Metric | Type | Labels |
| --- | --- | --- |
| `<bus>_message` | counter | `message` (class name), `label` (short class name) |
| `<bus>_message_error` | counter | `message`, `label`; incremented when a handler throws |

`<bus>` is the bus name with dots and dashes replaced by underscores, so the Pimcore bus yields
`messenger_bus_pimcore_core_message`. Messages without a bus name stamp are counted as `default_messenger_message`.

The counters only add up across workers if the storage is shared, see [Configuration](01-configuration.md#storage).
