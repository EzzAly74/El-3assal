<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Plugin;

use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\App\Response\Http as HttpResponse;
use Spartrak\B2bStorefront\Model\MembershipCookie;

/**
 * After Response\Http::sendVary(): the membership token is written beside
 * the vary cookie Magento has just written (Model\MembershipCookie).
 *
 * WHY HERE AND NOT IN A CONTROLLER PLUGIN
 * =======================================
 * When the built-in page cache stores a page it removes every Set-Cookie
 * header sent so far (PageCache\Kernel::process() → PhpCookieDisabler), so a
 * cookie written while the page was being built would never reach the
 * browser. sendVary() runs after that, as the response is sent — which is
 * exactly why Magento writes its own vary cookie there.
 */
class RenewMembershipCookie
{
    public function __construct(
        private readonly MembershipCookie $membershipCookie,
        private readonly HttpContext $httpContext
    ) {
    }

    /**
     * @param mixed $result sendVary() returns nothing
     */
    public function afterSendVary(HttpResponse $subject, mixed $result = null): mixed
    {
        $this->membershipCookie->renew($this->httpContext->getVaryString());

        return $result;
    }
}
