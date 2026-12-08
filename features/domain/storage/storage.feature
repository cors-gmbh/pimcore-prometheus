@domain @prometheus_storage
Feature: The storage factory
    In order to keep the messenger counters across processes
    As a project developer
    I need StorageFactory to create a Redis storage from a DSN

    The factory accepts "redis:" DSNs only and opens the connection right away. There is no Redis server in the test
    environment (locally nor in CI), so a working Redis storage and its key prefix "prom_" are not covered; the
    scenarios cover which DSNs it accepts and that an accepted one goes to Symfony's Redis connection. The test app
    itself runs on the bundle's default storage, Prometheus\Storage\InMemory (config/services_test.yaml).

    Scenario Outline: A DSN of another kind is rejected
        When a metrics storage is created for the DSN "<dsn>"
        Then the storage factory rejects the DSN with the message 'Unsupported DSN "<dsn>". Only Redis is supported'

        Examples:
            | dsn                         |
            | memcached://127.0.0.1:11211 |
            | apcu://                     |
            | in-memory                   |
            | REDIS://127.0.0.1:6379      |
            | 127.0.0.1:6379              |

    Scenario: A Redis DSN is passed to Symfony's Redis connection, which is opened right away
        When a metrics storage is created for the DSN "redis://127.0.0.1:1"
        Then the storage factory accepts the DSN and fails to connect to Redis
