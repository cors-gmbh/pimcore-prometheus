@domain @prometheus_collectors
Feature: The collectors of the bundle
    In order to monitor a Pimcore installation
    As an operator
    I need its versions, table sizes, bundles and sites as gauges

    PimcoreMetrics reports the Pimcore and the MySQL version and one gauge per table (and none per view) with the row
    count of information_schema.TABLES. InnoDB keeps those counts as cached estimates, so the scenarios refresh them
    (ANALYZE TABLE) before they scrape. BundleMetrics reports every active Pimcore bundle with its Composer package (the
    package with the deepest install path that contains the bundle class) and its installation state. SitesMetrics
    reports every Pimcore site.

    Scenario: The Pimcore and the MySQL version
        When Prometheus scrapes the metrics endpoint
        Then the metric "cors_pimcore_pimcore_version" is a gauge with the help "Version of Pimcore"
        And the metric "cors_pimcore_pimcore_version" has the value 1 and the labels:
            | label    | value             |
            | env      | test              |
            | exporter | cors              |
            | type     | pimcore_version   |
            | version  | %pimcore_version% |
        And the metric "cors_pimcore_mysql_version" is a gauge with the help "Version of MySQL"
        And the metric "cors_pimcore_mysql_version" has the value 1 and the labels:
            | label    | value                 |
            | env      | test                  |
            | exporter | cors                  |
            | type     | pimcore_mysql_version |
            | version  | %mysql_version%       |

    Scenario: Every table reports its row count
        Given the database has the table "behat_orders" with 3 rows
        And the database has the table "behat_carts" with 0 rows
        When Prometheus scrapes the metrics endpoint
        Then the metric "cors_pimcore_table_behat_orders" is a gauge with the help "Table of Pimcore"
        And the metric "cors_pimcore_table_behat_orders" has the value 3 and the labels:
            | label    | value          |
            | env      | test           |
            | exporter | cors           |
            | type     | pimcore_tables |
        And the metric "cors_pimcore_table_behat_carts" has the value 0 and the labels:
            | label    | value          |
            | env      | test           |
            | exporter | cors           |
            | type     | pimcore_tables |

    Scenario: The row count of a Pimcore table follows its data
        Given there is a document-page at path "/" with key "shop"
        And the document-page is a Site
        And the site has main-domain "shop.example.org"
        And there is a document-page at path "/" with key "outlet"
        And the document-page is a Site
        And the site has main-domain "outlet.example.org"
        And the row count statistics of the table "sites" are up to date
        When Prometheus scrapes the metrics endpoint
        Then the metric "cors_pimcore_table_sites" has the value 2 and the labels:
            | label    | value          |
            | env      | test           |
            | exporter | cors           |
            | type     | pimcore_tables |

    Scenario: Views report no row count
        Given the database has the table "behat_orders" with 2 rows
        And the database has the view "behat_open_orders" of the table "behat_orders"
        When Prometheus scrapes the metrics endpoint
        Then the metric "cors_pimcore_table_behat_orders" has the value 2 and the labels:
            | label    | value          |
            | env      | test           |
            | exporter | cors           |
            | type     | pimcore_tables |
        And the metric "cors_pimcore_table_behat_open_orders" is not exposed

    # Suspected bug: PimcoreMetrics uses the table name in the metric name as it is. MySQL allows table names that are
    # no valid Prometheus metric names (here a dash); registering the gauge throws, and the whole endpoint answers 500
    # instead of reporting the other metrics. SitesMetrics replaces dots and dashes for the same reason.
    @wip
    Scenario: A table whose name is no valid metric name does not break the endpoint
        Given the database has the table "behat_order-items" with 2 rows
        And the database has the table "behat_orders" with 1 row
        When Prometheus scrapes the metrics endpoint
        Then the metric "cors_pimcore_table_behat_orders" has the value 1 and the labels:
            | label    | value          |
            | env      | test           |
            | exporter | cors           |
            | type     | pimcore_tables |

    Scenario: The bundle reports itself with its root Composer package
        When Prometheus scrapes the metrics endpoint
        Then the metric "cors_pimcore_bundle_cors_prometheus_bundle" is a gauge with the help "Bundle CORS - Prometheus Bundle"
        And the metric "cors_pimcore_bundle_cors_prometheus_bundle" has the value 1 and the labels:
            | label              | value                             |
            | env                | test                              |
            | type               | pimcore_bundle                    |
            | name               | cors_prometheus_bundle            |
            | version            | %pretty_version(cors/prometheus)% |
            | description        | CORS Prometheus Bundle            |
            | class              | CORS\Bundle\PrometheusBundle\CORSPrometheusBundle |
            | short_name         | CORSPrometheusBundle              |
            | installed          | 1                                 |
            | can_be_installed   |                                   |
            | can_be_uninstalled |                                   |
            | can_be_updated     |                                   |
            | composer_package   | cors/prometheus                   |
            | composer_version   | %version(cors/prometheus)%        |
            | exporter           | cors                              |

    Scenario: A bundle in a vendor package belongs to that package, not to the root package that contains it
        When Prometheus scrapes the metrics endpoint
        Then the label "composer_package" of the metric "cors_pimcore_bundle_pimcore_studio_backend_bundle" is "pimcore/studio-backend-bundle"
        And the label "version" of the metric "cors_pimcore_bundle_pimcore_studio_backend_bundle" is "%pretty_version(pimcore/studio-backend-bundle)%"
        And the label "composer_version" of the metric "cors_pimcore_bundle_pimcore_studio_backend_bundle" is "%version(pimcore/studio-backend-bundle)%"
        And the label "composer_package" of the metric "cors_pimcore_bundle_pimcore_generic_execution_engine_bundle" is "pimcore/pimcore"
        And the label "composer_package" of the metric "cors_pimcore_bundle_core_shop_test_bundle" is "coreshop/core-shop"

    Scenario: The installation state of an installed bundle comes from Pimcore's bundle manager
        When Prometheus scrapes the metrics endpoint
        Then the label "installed" of the metric "cors_pimcore_bundle_pimcore_studio_backend_bundle" is "1"
        And the label "can_be_installed" of the metric "cors_pimcore_bundle_pimcore_studio_backend_bundle" is ""
        And the label "can_be_uninstalled" of the metric "cors_pimcore_bundle_pimcore_studio_backend_bundle" is "1"
        And the label "can_be_uninstalled" of the metric "cors_pimcore_bundle_pimcore_open_search_client_bundle" is ""

    # Suspected bug: BundleMetrics asks the bundle manager for getActiveBundles() with its default $onlyInstalled =
    # true, so a registered bundle that is not installed is not reported at all, and the labels "installed" and
    # "can_be_installed" can only ever be "1" and "". A bundle waiting for its installation is exactly what the labels
    # would show.
    @wip
    Scenario: A registered bundle that is not installed is reported as such
        Given Pimcore does not record the bundle "Pimcore\Bundle\StudioUiBundle\PimcoreStudioUiBundle" as installed
        When Prometheus scrapes the metrics endpoint
        Then the label "installed" of the metric "cors_pimcore_bundle_pimcore_studio_ui_bundle" is ""
        And the label "can_be_installed" of the metric "cors_pimcore_bundle_pimcore_studio_ui_bundle" is "1"
        And the label "can_be_uninstalled" of the metric "cors_pimcore_bundle_pimcore_studio_ui_bundle" is ""

    Scenario: Without sites there is no site metric
        When Prometheus scrapes the metrics endpoint
        Then no metric starting with "cors_pimcore_site_" is exposed

    Scenario: Every site reports its domains and its root document
        Given there is a document-page at path "/" with key "shop"
        And the document-page is a Site
        And the site has main-domain "shop.example-store.org"
        And the site has additional-domains "www.example-store.org,example-store.org"
        And the site redirects to its main domain
        And there is a document-page at path "/" with key "outlet"
        And the document-page is a Site
        And the site has main-domain "Outlet.example.org"
        When Prometheus scrapes the metrics endpoint
        Then the metric "cors_pimcore_site_shop_example_store_org" is a gauge with the help "Site shop.example-store.org"
        And the metric "cors_pimcore_site_shop_example_store_org" has the value 1 and the labels:
            | label                   | value                                   |
            | env                     | test                                    |
            | type                    | pimcore_site                            |
            | main_domain             | shop.example-store.org                  |
            | domains                 | www.example-store.org, example-store.org |
            | redirect_to_main_domain | 1                                       |
            | root_document           | shop                                    |
            | exporter                | cors                                    |
        And the metric "cors_pimcore_site_outlet_example_org" has the value 1 and the labels:
            | label                   | value              |
            | env                     | test               |
            | type                    | pimcore_site       |
            | main_domain             | Outlet.example.org |
            | domains                 |                    |
            | redirect_to_main_domain |                    |
            | root_document           | outlet             |
            | exporter                | cors               |

    # Suspected bug: the metric name of a site is its main domain with dots and dashes replaced; an internationalised
    # domain keeps its non-ASCII letters, which no metric name may contain. Registering the gauge throws and the whole
    # endpoint answers 500.
    @wip
    Scenario: A site with an internationalised main domain does not break the endpoint
        Given there is a document-page at path "/" with key "shop"
        And the document-page is a Site
        And the site has main-domain "bücher.example.org"
        When Prometheus scrapes the metrics endpoint
        Then the metric "cors_pimcore_pimcore_version" has 1 sample
