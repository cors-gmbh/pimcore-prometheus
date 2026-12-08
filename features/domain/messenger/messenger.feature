@domain @prometheus_messenger
Feature: Messenger metrics
    In order to see what the workers do
    As an operator
    I need counters of the messages a worker receives and of those whose handler fails

    PrometheusMiddleware counts every message a bus receives from a transport as "<bus>_message" and, if its handler
    throws, as "<bus>_message_error", labelled with the message class and its short name. Dots and dashes of the bus
    name become underscores. The bundle adds the middleware to "messenger.bus.pimcore-core" and "coreshop.bus"; the
    test app adds it to its own bus "behat.prometheus-bus". The queued messages go to a doctrine transport with one
    retry and no delay, which the scenarios consume with messenger:consume inside the Behat process. The middleware
    records no handling times, so there is nothing about timings to assert.

    Scenario: Handled messages of a worker are counted per bus and message class
        Given the queued message "first" is dispatched on the bus "messenger.bus.pimcore-core"
        And the queued message "second" is dispatched on the bus "messenger.bus.pimcore-core"
        And the queued message "third" is dispatched on the bus "coreshop.bus"
        When the worker consumes the queue
        And Prometheus scrapes the metrics endpoint
        Then the metric "messenger_bus_pimcore_core_message" is a counter with the help "Executed Messages"
        And the metric "messenger_bus_pimcore_core_message" has the value 2 and the labels:
            | label   | value                                                   |
            | message | CORS\Bundle\PrometheusBundle\Behat\Messenger\QueuedMessage |
            | label   | QueuedMessage                                           |
        And the metric "coreshop_bus_message" has the value 1 and the labels:
            | label   | value                                                   |
            | message | CORS\Bundle\PrometheusBundle\Behat\Messenger\QueuedMessage |
            | label   | QueuedMessage                                           |
        And the metric "messenger_bus_pimcore_core_message_error" is not exposed
        And the metric "coreshop_bus_message_error" is not exposed
        And the response contains the line:
            """
            messenger_bus_pimcore_core_message{message="CORS\\Bundle\\PrometheusBundle\\Behat\\Messenger\\QueuedMessage",label="QueuedMessage"} 2
            """

    Scenario: A message whose handler throws is counted as failed
        Given the queued message "broken" that fails 1 time is dispatched on the bus "messenger.bus.pimcore-core"
        And the queued message "fine" is dispatched on the bus "messenger.bus.pimcore-core"
        When the worker consumes the queue
        And Prometheus scrapes the metrics endpoint
        Then the metric "messenger_bus_pimcore_core_message_error" is a counter with the help "Failed Messages"
        And the metric "messenger_bus_pimcore_core_message_error" has the value 1 and the labels:
            | label   | value                                                   |
            | message | CORS\Bundle\PrometheusBundle\Behat\Messenger\QueuedMessage |
            | label   | QueuedMessage                                           |

    # Suspected bug: the middleware marks the envelope with a PrometheusStamp before it calls the handler and skips
    # every envelope that already carries one. The stamp is not "non-sendable", so the retry the worker sends back to
    # the transport carries it, and neither the redelivery nor its failure is counted (here: 3 deliveries, counted
    # as 1 received, 1 failed). The README says the middleware counts every message a worker receives.
    @wip
    Scenario: Every delivery of a retried message is counted
        Given the queued message "flaky" that fails 1 time is dispatched on the bus "messenger.bus.pimcore-core"
        And the queued message "broken" that fails 2 times is dispatched on the bus "messenger.bus.pimcore-core"
        When the worker consumes the queue
        And Prometheus scrapes the metrics endpoint
        Then the handler was called 2 times for the message "flaky"
        And the handler was called 2 times for the message "broken"
        And the metric "messenger_bus_pimcore_core_message" has the value 4 and the labels:
            | label   | value                                                   |
            | message | CORS\Bundle\PrometheusBundle\Behat\Messenger\QueuedMessage |
            | label   | QueuedMessage                                           |
        And the metric "messenger_bus_pimcore_core_message_error" has the value 3 and the labels:
            | label   | value                                                   |
            | message | CORS\Bundle\PrometheusBundle\Behat\Messenger\QueuedMessage |
            | label   | QueuedMessage                                           |

    Scenario: Dots and dashes of the bus name become underscores
        Given the sync message "now" is dispatched on the bus "behat.prometheus-bus"
        When Prometheus scrapes the metrics endpoint
        Then the metric "behat_prometheus_bus_message" has the value 1 and the labels:
            | label   | value                                                 |
            | message | CORS\Bundle\PrometheusBundle\Behat\Messenger\SyncMessage |
            | label   | SyncMessage                                           |

    Scenario: A message handled through the sync transport is received, so it is counted, and so is its failure
        Given the sync message "now" that fails 1 time is dispatched on the bus "behat.prometheus-bus"
        When Prometheus scrapes the metrics endpoint
        Then dispatching the message "now" failed
        And the metric "behat_prometheus_bus_message" has the value 1 and the labels:
            | label   | value                                                 |
            | message | CORS\Bundle\PrometheusBundle\Behat\Messenger\SyncMessage |
            | label   | SyncMessage                                           |
        And the metric "behat_prometheus_bus_message_error" has the value 1 and the labels:
            | label   | value                                                 |
            | message | CORS\Bundle\PrometheusBundle\Behat\Messenger\SyncMessage |
            | label   | SyncMessage                                           |

    Scenario: A message handled without a transport is not received by a worker and not counted
        Given the unrouted message "direct" is dispatched on the bus "coreshop.bus"
        And the unrouted message "failing" that fails 1 time is dispatched on the bus "messenger.bus.pimcore-core"
        When Prometheus scrapes the metrics endpoint
        Then the handler was called 1 time for the message "direct"
        And dispatching the message "failing" failed
        And no metric starting with "coreshop_bus_" is exposed
        And no metric starting with "messenger_bus_pimcore_core_" is exposed

    Scenario: A queued message is not counted when it is sent, only when a worker receives it
        Given the queued message "waiting" is dispatched on the bus "messenger.bus.pimcore-core"
        When Prometheus scrapes the metrics endpoint
        Then no metric starting with "messenger_bus_pimcore_core_" is exposed
