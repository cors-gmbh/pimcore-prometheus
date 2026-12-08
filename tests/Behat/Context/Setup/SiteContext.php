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
use Behat\Step\Given;
use Pimcore\Model\Site;

/**
 * Completes the site steps of the testing kit (CoreShop\Bundle\TestBundle\Context\Setup\SiteContext).
 */
final class SiteContext implements Context
{
    #[Given('/^the (site) redirects to its main domain$/')]
    public function theSiteRedirectsToItsMainDomain(Site $site): void
    {
        $site->setRedirectToMainDomain(true);
        $site->save();
    }
}
