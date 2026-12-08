@domain @prometheus_endpoint
Feature: The metrics endpoint
    In order to scrape a Pimcore installation
    As Prometheus
    I need a /metrics endpoint that answers in the Prometheus text format

    The route is imported by the project (here: config/routes/cors_prometheus.yaml of the test app). The bundle has no
    access control of its own: the README leaves it to the project (web server rule or a request listener keyed on
    the route name "cors_prometheus").

    Scenario: An anonymous client reads the metrics in the Prometheus text format
        When an anonymous client sends a GET request to "/metrics"
        Then the response status is 200
        And the response content type is "text/plain; version=0.0.4; charset=UTF-8"
        And the request was handled by the route "cors_prometheus"
        And the response is valid Prometheus text format

    Scenario: The endpoint has no access control of its own, so it answers any method without credentials
        When an anonymous client sends a POST request to "/metrics"
        Then the response status is 200
        And the request was handled by the route "cors_prometheus"
        And the response is valid Prometheus text format

    Scenario: Only /metrics is the endpoint
        When an anonymous client sends a GET request to "/metrics/anything"
        Then the response status is 404

    Scenario: The metric families are sorted by name, storage metrics and collector metrics alike
        Given the metrics storage holds the counter "zz_jobs" with the value 2
        And the metrics storage holds the gauge "aa_queue_length" with the value 7
        And the custom collector reports the gauge "orders" with the value 3 and the help "Orders"
        When Prometheus scrapes the metrics endpoint
        Then the metric families are sorted by name
        And the metric "aa_queue_length" has the value 7
        And the metric "zz_jobs" has the value 2
        And the metric "cors_pimcore_orders" has the value 3 and the labels:
            | label | value |
            | env   | test  |

    Scenario: Every collector metric is a gauge in the namespace cors_pimcore and carries the kernel environment
        Given the custom collector reports the gauge "orders" with the value 3, the help "Open orders" and the labels:
            | label  | value  |
            | type   | orders |
            | status | open   |
        When Prometheus scrapes the metrics endpoint
        Then the metric "cors_pimcore_orders" is a gauge with the help "Open orders"
        And the metric "cors_pimcore_orders" has the value 3 and the labels:
            | label  | value  |
            | env    | test   |
            | type   | orders |
            | status | open   |
        And the response contains the line:
            """
            cors_pimcore_orders{env="test",type="orders",status="open"} 3
            """

    Scenario: The storage's own default metric about PHP is exposed next to the collector metrics
        When Prometheus scrapes the metrics endpoint
        Then the metric "php_info" is a gauge with the help "Information about the PHP environment."
        And the metric "php_info" has the value 1 and the labels:
            | label   | value         |
            | version | %php_version% |

    Scenario: A scenario writes a counter into the metrics storage
        Given the metrics storage holds the counter "isolation_check" with the value 1
        When Prometheus scrapes the metrics endpoint
        Then the metric "isolation_check" has the value 1

    Scenario: The next scenario starts with a fresh metrics storage
        The kernel of the test app, and with it the in-memory storage, is booted anew for every scenario.

        When Prometheus scrapes the metrics endpoint
        Then the metric "isolation_check" is not exposed

    Scenario: Gauges of the namespace cors_pimcore left in the storage by earlier versions are not exposed
        Earlier versions wrote the collector gauges into the configured storage, where a persistent one (Redis) still
        holds them with outdated labels. Other gauges and all counters of the storage stay.

        Given the metrics storage holds the gauge "cors_pimcore_bundle_removed_bundle" with the value 1
        And the metrics storage holds the gauge "cors_pimcore_pimcore_version" with the value 5
        And the metrics storage holds the counter "cors_pimcore_exports" with the value 4
        And the metrics storage holds the gauge "app_queue_length" with the value 9
        When Prometheus scrapes the metrics endpoint
        Then the metric "cors_pimcore_bundle_removed_bundle" is not exposed
        And the metric "cors_pimcore_pimcore_version" has the value 1 and the labels:
            | label   | value             |
            | env     | test              |
            | exporter| cors              |
            | type    | pimcore_version   |
            | version | %pimcore_version% |
        And the metric "cors_pimcore_exports" is a counter with the help "Written to the storage before the scrape"
        And the metric "cors_pimcore_exports" has the value 4
        And the metric "app_queue_length" has the value 9

    Scenario: Collector metrics are a snapshot of every request and never written into the storage
        Given the custom collector reports the gauge "orders" with the value 3 and the help "Orders"
        When Prometheus scrapes the metrics endpoint
        Then the metric "cors_pimcore_orders" has the value 3 and the labels:
            | label | value |
            | env   | test  |
        And the metrics storage holds no metric starting with "cors_pimcore_"
