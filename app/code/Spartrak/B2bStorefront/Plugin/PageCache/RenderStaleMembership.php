<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Plugin\PageCache;

use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Response\Http as HttpResponse;
use Spartrak\B2bStorefront\Model\MembershipCookie;

/**
 * Around the built-in full-page cache's lookup (Kernel::load(), called by
 * Magento_PageCache's FrontController\BuiltinPlugin before any controller
 * runs): a browser whose membership token is out of date gets a rendered
 * page instead of the cached one.
 *
 * The lookup is keyed by the browser's `X-Magento-Vary` cookie, which
 * records the customer group it was signed in under. After an approval that
 * cookie still names the retail group, so the cache would keep handing out
 * retail pages until the shopper signed in again. Rendering this one request
 * lets Plugin\SyncCustomerGroup move the session to the new group before the
 * page is built; the page is then cached under the NEW group (Magento keys
 * the save by the request's HTTP context, not by the old cookie), and the
 * response renews both cookies, so the next page view is a cache hit again.
 *
 * Cost on an ordinary hit: one cache read, and only for browsers that carry
 * a vary cookie at all (Model\MembershipCookie::isStale()).
 */
class RenderStaleMembership
{
    public function __construct(
        private readonly MembershipCookie $membershipCookie
    ) {
    }

    /**
     * @return HttpResponse|false
     */
    public function aroundLoad(Kernel $subject, callable $proceed): HttpResponse|false
    {
        if ($this->membershipCookie->isStale()) {
            return false;
        }

        $response = $proceed();

        if ($response !== false) {
            $this->membershipCookie->markServedFromCache();
        }

        return $response;
    }
}
