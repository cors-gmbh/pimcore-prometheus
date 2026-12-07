@domain @prometheus_custom_collectors
Feature: Custom metrics collectors
    In order to expose metrics of my own
    As a project developer
    I need to tag a MetricsCollectorInterface service with "cors.metrics_collector"

    The test app tags two collectors (tests/Behat/Resources/config/services/app.yml): ScenarioMetricsCollector with
    the type "scenario", which reports what a scenario hands it, and WarehouseMetrics without a type, which reports
    the gauge "warehouse_stock" with the value 42.

    Scenario: The compiler pass registers the collectors of the bundle and of the project
        Then the registered metrics collector types are "pimcore, bundles, sites, scenario, warehouse_metrics"
        And the metrics collector registry holds the type "pimcore" as "CORS\Bundle\PrometheusBundle\Metrics\PimcoreMetrics"
        And the metrics collector registry holds the type "bundles" as "CORS\Bundle\PrometheusBundle\Metrics\BundleMetrics"
        And the metrics collector registry holds the type "sites" as "CORS\Bundle\PrometheusBundle\Metrics\SitesMetrics"
        And the metrics collector registry holds the type "scenario" as "CORS\Bundle\PrometheusBundle\Behat\Metrics\ScenarioMetricsCollector"

    Scenario: A collector tagged without a type gets the underscored short class name as its type
        Then the metrics collector registry holds the type "warehouse_metrics" as "CORS\Bundle\PrometheusBundle\Behat\Metrics\WarehouseMetrics"

    Scenario: The metrics of a project collector are exposed
        When Prometheus scrapes the metrics endpoint
        Then the metric "cors_pimcore_warehouse_stock" is a gauge with the help "Items in stock"
        And the metric "cors_pimcore_warehouse_stock" has the value 42 and the labels:
            | label     | value     |
            | env       | test      |
            | type      | warehouse |
            | warehouse | main      |

    Scenario: Gauge values keep their fraction and their sign
        Given the custom collector reports the gauge "temperature" with the value -3.5 and the help "Temperature"
        And the custom collector reports the gauge "load" with the value 0.25 and the help "Load"
        When Prometheus scrapes the metrics endpoint
        Then the metric "cors_pimcore_temperature" has the value -3.5 and the labels:
            | label | value |
            | env   | test  |
        And the metric "cors_pimcore_load" has the value 0.25 and the labels:
            | label | value |
            | env   | test  |

    Scenario: The kernel environment cannot be overwritten by a collector
        A collector's own "env" label replaces the value, as the composite collector merges the collector's labels
        over it; the position of the label stays first.

        Given the custom collector reports the gauge "orders" with the value 1, the help "Orders" and the labels:
            | label | value      |
            | env   | production |
        When Prometheus scrapes the metrics endpoint
        Then the response contains the line:
            """
            cors_pimcore_orders{env="production"} 1
            """

    Scenario: A second metric of the same name with other labels is dropped, the endpoint does not fail
        Given the custom collector reports the gauge "orders" with the value 3, the help "Orders" and the labels:
            | label  | value |
            | status | open  |
        And the custom collector reports the gauge "orders" with the value 5, the help "All orders" and the labels:
            | label   | value |
            | channel | web   |
        When Prometheus scrapes the metrics endpoint
        Then the metric "cors_pimcore_orders" is a gauge with the help "Orders"
        And the metric "cors_pimcore_orders" has the value 3 and the labels:
            | label  | value |
            | env    | test  |
            | status | open  |

    # Suspected bug: the controller keeps only the first Metric of a name, also when a second one has the same label
    # names and only other label values. One gauge with a sample per label set is the usual Prometheus model (e.g.
    # orders by status), but a collector cannot report it: every sample after the first is silently dropped.
    @wip
    Scenario: A collector reports several samples of one gauge
        Given the custom collector reports the gauge "orders" with the value 3, the help "Orders" and the labels:
            | label  | value |
            | status | open  |
        And the custom collector reports the gauge "orders" with the value 5, the help "Orders" and the labels:
            | label  | value   |
            | status | shipped |
        When Prometheus scrapes the metrics endpoint
        Then the metric "cors_pimcore_orders" has 2 samples
        And the metric "cors_pimcore_orders" has a sample with the value 5 and the labels:
            | label  | value   |
            | env    | test    |
            | status | shipped |

    Scenario: Label values are escaped
        Backslashes, double quotes and line feeds in label values are escaped as \\, \" and \n; booleans become "1"
        and "" (see the labels "installed" and "redirect_to_main_domain" of the bundle's own collectors).

        Given the custom collector reports the gauge "files" with the value 1, the help "Files" and the label "path" set to:
            """
            C:\Data\"quoted"
            second line
            """
        When Prometheus scrapes the metrics endpoint
        Then the response is valid Prometheus text format
        And the response contains the line:
            """
            cors_pimcore_files{env="test",path="C:\\Data\\\"quoted\"\nsecond line"} 1
            """

    # Suspected bug: help texts go into the "# HELP" line unescaped (neither the controller nor promphp's
    # RenderTextFormat escape them), so a line feed in a help text (a bundle's nice name, a site domain, a project
    # collector's text) ends the HELP line and turns the rest into a line Prometheus rejects: the whole scrape fails.
    @wip
    Scenario: Help texts are escaped
        Given the custom collector reports the gauge "files" with the value 1 and the help:
            """
            Files in C:\Data
            second line
            """
        When Prometheus scrapes the metrics endpoint
        Then the response is valid Prometheus text format
        And the metric "cors_pimcore_files" has the help:
            """
            Files in C:\Data
            second line
            """

    Scenario: A metric name that is no valid Prometheus name fails the request
        Given the custom collector reports the gauge "orders-open" with the value 1 and the help "Orders"
        When an anonymous client sends a GET request to "/metrics"
        Then the response status is 500

    Scenario: Two collectors of the same type cannot both be registered
        When a container is built with these tagged metrics collectors:
            | service | class                                                     | type      |
            | first   | CORS\Bundle\PrometheusBundle\Behat\Metrics\WarehouseMetrics | warehouse |
            | second  | CORS\Bundle\PrometheusBundle\Behat\Metrics\WarehouseMetrics | warehouse |
        Then the collector registry cannot be created: 'metrics-collector of type "warehouse" already exists.'

    Scenario: A tagged service that is no metrics collector cannot be registered
        When a container is built with these tagged metrics collectors:
            | service | class     | type  |
            | broken  | ArrayObject | array |
        Then the collector registry cannot be created: 'Metrics-collector needs to implement "CORS\Bundle\PrometheusBundle\Metrics\MetricsCollectorInterface", "ArrayObject" given.'

    Scenario: A container built from the bundle with a project collector registers it next to the built-in ones
        When a container is built with these tagged metrics collectors:
            | service   | class                                                       | type |
            | warehouse | CORS\Bundle\PrometheusBundle\Behat\Metrics\WarehouseMetrics |      |
        Then the collector registry can be created with the types "warehouse_metrics, pimcore, bundles, sites"
