<?php

declare(strict_types=1);

/*
 * CORS GmbH
 *
 * This source file is available under the MIT license
 *
 * Full copyright and license information is available in
 * LICENSE.md which is distributed with this source code.
 *
 * @copyright  Copyright (c) CORS GmbH (https://www.cors.gmbh)
 * @license    https://opensource.org/license/mit MIT
 *
 */

namespace CORS\Bundle\PrometheusBundle\Behat\Context\Setup;

use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use CORS\Bundle\PrometheusBundle\Behat\Metrics\ScenarioMetricsCollector;
use CORS\Bundle\PrometheusBundle\Metrics\Metric;
use Prometheus\CollectorRegistry;

/**
 * What the custom collector of the test app reports, and what the metrics storage already holds when a scenario
 * scrapes the endpoint (as a Redis storage would after earlier requests and other processes).
 */
final class MetricsContext implements Context
{
    public function __construct(
        private ScenarioMetricsCollector $collector,
        private CollectorRegistry $storageRegistry,
    ) {
    }

    #[Given('/^the custom collector reports the gauge "([^"]+)" with the value (\S+) and the help "([^"]*)"$/')]
    #[Given('/^the custom collector reports the gauge "([^"]+)" with the value (\S+), the help "([^"]*)" and the labels:$/')]
    public function theCustomCollectorReportsTheGauge(string $name, string $value, string $help, ?TableNode $labels = null): void
    {
        $this->collector->report(new Metric($name, $this->labels($labels), $help, (float) $value));
    }

    #[Given('/^the custom collector reports the gauge "([^"]+)" with the value (\S+) and the help:$/')]
    public function theCustomCollectorReportsTheGaugeWithTheHelpText(string $name, string $value, PyStringNode $help): void
    {
        $this->collector->report(new Metric($name, [], $help->getRaw(), (float) $value));
    }

    /**
     * A label value given as a PyString, for line feeds and other characters a table cell cannot carry.
     */
    #[Given('/^the custom collector reports the gauge "([^"]+)" with the value (\S+), the help "([^"]*)" and the label "([^"]+)" set to:$/')]
    public function theCustomCollectorReportsTheGaugeWithTheLabel(
        string $name,
        string $value,
        string $help,
        string $label,
        PyStringNode $labelValue,
    ): void {
        $this->collector->report(new Metric($name, [$label => $labelValue->getRaw()], $help, (float) $value));
    }

    #[Given('/^the metrics storage holds the (gauge|counter) "([^"]+)" with the value (\d+)$/')]
    public function theMetricsStorageHolds(string $type, string $name, int $value): void
    {
        if ('gauge' === $type) {
            $this->storageRegistry->getOrRegisterGauge('', $name, 'Written to the storage before the scrape')->set($value);

            return;
        }

        $this->storageRegistry->getOrRegisterCounter('', $name, 'Written to the storage before the scrape')->incBy($value);
    }

    #[Then('the metrics storage holds no metric starting with :prefix')]
    public function theMetricsStorageHoldsNoMetricStartingWith(string $prefix): void
    {
        foreach ($this->storageRegistry->getMetricFamilySamples() as $family) {
            if (str_starts_with($family->getName(), $prefix)) {
                throw new \RuntimeException(sprintf('The storage holds "%s".', $family->getName()));
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function labels(?TableNode $labels): array
    {
        $values = [];

        foreach ($labels?->getHash() ?? [] as $row) {
            $values[$row['label']] = $row['value'];
        }

        return $values;
    }
}
