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

namespace CORS\Bundle\PrometheusBundle\Behat\Context\Domain;

use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use CORS\Bundle\PrometheusBundle\Behat\Service\Exposition;
use CORS\Bundle\PrometheusBundle\Behat\Service\ValuePlaceholders;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Webmozart\Assert\Assert;

/**
 * Requests to the metrics endpoint and what the response exposes. The requests go through the HTTP kernel of the test
 * app in the Behat process (routing, firewalls, listeners, controller, response), so the scenarios see the in-memory
 * metrics storage the steps before them wrote to. Every response with status 200 has to be valid Prometheus text
 * format (Exposition::parse()).
 */
final class MetricsEndpointContext implements Context
{
    private ?Request $request = null;

    private ?Response $response = null;

    private ?Exposition $exposition = null;

    public function __construct(
        private KernelInterface $kernel,
        private ValuePlaceholders $placeholders,
    ) {
    }

    #[When('Prometheus scrapes the metrics endpoint')]
    public function prometheusScrapesTheMetricsEndpoint(): void
    {
        $this->request('GET', '/metrics');

        Assert::same(
            $this->getResponse()->getStatusCode(),
            200,
            sprintf("The metrics endpoint answered with status %%s:\n%s", (string) $this->getResponse()->getContent()),
        );
    }

    #[When('/^an anonymous client sends a (GET|POST|HEAD) request to "([^"]+)"$/')]
    public function anAnonymousClientSendsARequestTo(string $method, string $path): void
    {
        $this->request($method, $path);
    }

    #[Then('the response status is :status')]
    public function theResponseStatusIs(int $status): void
    {
        Assert::same($this->getResponse()->getStatusCode(), $status);
    }

    #[Then('the response content type is :contentType')]
    public function theResponseContentTypeIs(string $contentType): void
    {
        Assert::same($this->getResponse()->headers->get('Content-Type'), $contentType);
    }

    #[Then('the request was handled by the route :route')]
    public function theRequestWasHandledByTheRoute(string $route): void
    {
        Assert::notNull($this->request);
        Assert::same($this->request->attributes->get('_route'), $route);
    }

    #[Then('the response is valid Prometheus text format')]
    public function theResponseIsValidPrometheusTextFormat(): void
    {
        $this->getExposition();
    }

    #[Then('the metric families are sorted by name')]
    public function theMetricFamiliesAreSortedByName(): void
    {
        $names = $this->getExposition()->getFamilyNames();
        $sorted = $names;
        sort($sorted, \SORT_STRING);

        Assert::same($names, $sorted);
    }

    #[Then('/^the metric "([^"]+)" is an? (gauge|counter) with the help "([^"]*)"$/')]
    public function theMetricIsOfTypeWithTheHelp(string $name, string $type, string $help): void
    {
        $family = $this->getExposition()->getFamily($name);

        Assert::same($family['type'], $type, sprintf('The metric "%s" is a %%s, expected %%s.', $name));
        Assert::same($family['help'], $this->placeholders->resolve($help));
    }

    #[Then('the metric :name has the help:')]
    public function theMetricHasTheHelp(string $name, PyStringNode $help): void
    {
        Assert::same($this->getExposition()->getFamily($name)['help'], $help->getRaw());
    }

    #[Then('the metric :name is not exposed')]
    public function theMetricIsNotExposed(string $name): void
    {
        Assert::false($this->getExposition()->hasFamily($name), sprintf('The metric "%s" is exposed.', $name));
    }

    #[Then('/^no metric starting with "([^"]+)" is exposed$/')]
    public function noMetricStartingWithIsExposed(string $prefix): void
    {
        $matching = array_filter(
            $this->getExposition()->getFamilyNames(),
            static fn (string $name): bool => str_starts_with($name, $prefix),
        );

        Assert::isEmpty($matching, sprintf('Exposed: %s', implode(', ', $matching)));
    }

    #[Then('/^the metric "([^"]+)" has (\d+) samples?$/')]
    public function theMetricHasSamples(string $name, int $count): void
    {
        Assert::count($this->getExposition()->getFamily($name)['samples'], $count);
    }

    /**
     * The metric has exactly one sample, with exactly the labels of the table (any order) and the value.
     */
    #[Then('/^the metric "([^"]+)" has the value (\S+)$/')]
    #[Then('/^the metric "([^"]+)" has the value (\S+) and the labels:$/')]
    public function theMetricHasTheValue(string $name, string $value, ?TableNode $labels = null): void
    {
        $samples = $this->getExposition()->getFamily($name)['samples'];

        Assert::count($samples, 1, sprintf('The metric "%s" has %%2$d samples, expected %%d.', $name));
        Assert::same($samples[0]['value'], $value, sprintf('The value of "%s" is %%s, expected %%2$s.', $name));
        Assert::same($this->sorted($samples[0]['labels']), $this->expectedLabels($labels));
    }

    /**
     * One of several samples of the metric has exactly the labels of the table and the value.
     */
    #[Then('/^the metric "([^"]+)" has a sample with the value (\S+) and the labels:$/')]
    public function theMetricHasASampleWithTheValue(string $name, string $value, TableNode $labels): void
    {
        $expected = $this->expectedLabels($labels);
        $samples = $this->getExposition()->getFamily($name)['samples'];

        foreach ($samples as $sample) {
            if ($this->sorted($sample['labels']) === $expected) {
                Assert::same($sample['value'], $value, sprintf('The value of "%s" is %%s, expected %%2$s.', $name));

                return;
            }
        }

        throw new \RuntimeException(sprintf(
            "The metric \"%s\" has no sample with these labels. Samples:\n%s",
            $name,
            json_encode($samples, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES),
        ));
    }

    #[Then('/^the label "([^"]+)" of the metric "([^"]+)" is "([^"]*)"$/')]
    public function theLabelOfTheMetricIs(string $label, string $name, string $value): void
    {
        $samples = $this->getExposition()->getFamily($name)['samples'];

        Assert::count($samples, 1);
        Assert::keyExists($samples[0]['labels'], $label);
        Assert::same($samples[0]['labels'][$label], $this->placeholders->resolve($value));
    }

    #[Then('the response contains the line:')]
    public function theResponseContainsTheLine(PyStringNode $line): void
    {
        $expected = $this->placeholders->resolve($line->getRaw());

        Assert::true(
            $this->getExposition()->hasLine($expected),
            sprintf("The response has no line\n%s\nResponse:\n%s", $expected, (string) $this->getResponse()->getContent()),
        );
    }

    private function request(string $method, string $path): void
    {
        $this->request = Request::create($path, $method);
        $this->exposition = null;
        $this->response = $this->kernel->handle($this->request, HttpKernelInterface::MAIN_REQUEST, true);
        $this->kernel->terminate($this->request, $this->response);
    }

    private function getResponse(): Response
    {
        Assert::notNull($this->response, 'No request was sent.');

        return $this->response;
    }

    private function getExposition(): Exposition
    {
        return $this->exposition ??= Exposition::parse((string) $this->getResponse()->getContent());
    }

    /**
     * @return array<string, string>
     */
    private function expectedLabels(?TableNode $labels): array
    {
        $expected = [];

        foreach ($labels?->getHash() ?? [] as $row) {
            $expected[$row['label']] = $this->placeholders->resolve($row['value']);
        }

        return $this->sorted($expected);
    }

    /**
     * @param array<string, string> $labels
     *
     * @return array<string, string>
     */
    private function sorted(array $labels): array
    {
        ksort($labels);

        return $labels;
    }
}
