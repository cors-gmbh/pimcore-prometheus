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

namespace CORS\Bundle\PrometheusBundle\Behat\Service;

use Composer\InstalledVersions;
use Doctrine\DBAL\Connection;
use Pimcore\Version;

/**
 * Expected values of the features that depend on the installation the scenarios run on rather than on their data:
 * "%pimcore_version%", "%mysql_version%", "%php_version%", "%pretty_version(<package>)%" and "%version(<package>)%"
 * (Composer's pretty and normalized version of an installed package; the root package's depends on the branch).
 */
final class ValuePlaceholders
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function resolve(string $value): string
    {
        return (string) preg_replace_callback(
            '/%(pimcore_version|mysql_version|php_version|pretty_version|version)(?:\(([^)]+)\))?%/',
            fn (array $match): string => match ($match[1]) {
                'pimcore_version' => Version::getVersion(),
                'mysql_version' => (string) $this->connection->fetchOne('SELECT VERSION()'),
                'php_version' => \PHP_VERSION,
                'pretty_version' => (string) InstalledVersions::getPrettyVersion($match[2] ?? ''),
                'version' => (string) InstalledVersions::getVersion($match[2] ?? ''),
            },
            $value,
        );
    }
}
