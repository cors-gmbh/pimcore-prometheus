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
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use CoreShop\Component\Registry\ServiceRegistryInterface;
use CORS\Bundle\PrometheusBundle\CORSPrometheusBundle;
use CORS\Bundle\PrometheusBundle\DependencyInjection\Compiler\MetricsCollectorPass;
use CORS\Bundle\PrometheusBundle\DependencyInjection\CORSPrometheusExtension;
use Doctrine\DBAL\Connection;
use Pimcore\Extension\Bundle\PimcoreBundleManager;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Webmozart\Assert\Assert;

/**
 * The compiler pass that collects the services tagged "cors.metrics_collector" into the collector registry: in the
 * container of the test app (which tags two collectors of its own, tests/Behat/Resources/config/services/app.yml) and
 * in a container a scenario builds from the bundle's extension and compiler pass, for tags the test app cannot carry
 * without breaking its own boot.
 */
final class CollectorRegistrationContext implements Context
{
    private ?\Throwable $error = null;

    private ?ServiceRegistryInterface $builtRegistry = null;

    public function __construct(
        private ContainerInterface $container,
        private ServiceRegistryInterface $registry,
        private Connection $connection,
        private PimcoreBundleManager $bundleManager,
    ) {
    }

    #[Then('the registered metrics collector types are :types')]
    public function theRegisteredMetricsCollectorTypesAre(string $types): void
    {
        $expected = array_map('trim', explode(',', $types));
        $parameter = $this->container->getParameter(MetricsCollectorPass::TAG . 's');
        Assert::isArray($parameter);
        $actual = array_keys($parameter);

        sort($expected);
        sort($actual);

        Assert::same($actual, $expected);
    }

    #[Then('the metrics collector registry holds the type :type as :class')]
    public function theMetricsCollectorRegistryHoldsTheTypeAs(string $type, string $class): void
    {
        Assert::true($this->registry->has($type), sprintf('The registry has no collector "%s".', $type));
        Assert::isInstanceOf($this->registry->get($type), $class);
    }

    /**
     * Builds a container from the bundle (extension and compiler pass) with the tagged services of the table, compiles
     * it and fetches the collector registry, which instantiates every collector.
     */
    #[When('a container is built with these tagged metrics collectors:')]
    public function aContainerIsBuiltWithTheseTaggedMetricsCollectors(TableNode $collectors): void
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.environment', 'test');
        (new CORSPrometheusExtension())->load([], $builder);
        (new CORSPrometheusBundle())->build($builder);

        // the dependencies of the bundle's own collectors, handed over from the test app after the compilation
        $builder->register('doctrine.dbal.default_connection')->setSynthetic(true)->setPublic(true);
        $builder->register(PimcoreBundleManager::class)->setSynthetic(true)->setPublic(true);

        foreach ($collectors->getHash() as $row) {
            $tag = '' === $row['type'] ? [] : ['type' => $row['type']];
            $builder->register($row['service'], $row['class'])->addTag(MetricsCollectorPass::TAG, $tag);
        }

        $this->error = null;
        $this->builtRegistry = null;

        try {
            $builder->compile();
            $builder->set('doctrine.dbal.default_connection', $this->connection);
            $builder->set(PimcoreBundleManager::class, $this->bundleManager);
            $registry = $builder->get('cors.registry.metrics_collector');
            Assert::isInstanceOf($registry, ServiceRegistryInterface::class);
            $this->builtRegistry = $registry;
        } catch (\Throwable $error) {
            $this->error = $error;
        }
    }

    #[Then('/^the collector registry can be created with the types "([^"]+)"$/')]
    public function theCollectorRegistryCanBeCreatedWithTheTypes(string $types): void
    {
        Assert::null($this->error, sprintf('The collector registry cannot be created: %s', $this->error?->getMessage() ?? ''));
        Assert::notNull($this->builtRegistry);
        $expected = array_map('trim', explode(',', $types));
        $actual = array_keys($this->builtRegistry->all());
        sort($expected);
        sort($actual);

        Assert::same($actual, $expected);
    }

    #[Then("/^the collector registry cannot be created: '(.+)'$/")]
    public function theCollectorRegistryCannotBeCreated(string $message): void
    {
        Assert::notNull($this->error, 'The collector registry was created.');
        Assert::same($this->error->getMessage(), $message);
    }
}
