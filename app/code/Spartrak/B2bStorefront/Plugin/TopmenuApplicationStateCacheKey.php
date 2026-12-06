<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Plugin;

use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Theme\Block\Html\Topmenu;

/**
 * The mobile menu drawer (theme block `spartrak.mobile_nav_drawer`, a
 * Topmenu with ttl 3600) now carries the "Join as a distributor or company"
 * button, which is shown only until an application is submitted. A block
 * cache keyed on the template and store alone would serve one visitor's
 * answer to everyone, so a Topmenu that opts in with the layout argument
 * `vary_by_b2b_application_state` also keys on the same HTTP-context flag
 * the full-page cache varies on (Plugin\ApplicationStateContext): two cache
 * entries, both right. The desktop menu does not opt in and is unchanged.
 */
class TopmenuApplicationStateCacheKey
{
    public function __construct(
        private readonly HttpContext $httpContext
    ) {
    }

    /**
     * @param array<int|string, mixed> $result
     * @return array<int|string, mixed>
     */
    public function afterGetCacheKeyInfo(Topmenu $subject, array $result): array
    {
        if (!$subject->getData('vary_by_b2b_application_state')) {
            return $result;
        }

        $result[ApplicationStateContext::CONTEXT_KEY] = (int) (bool) $this->httpContext->getValue(
            ApplicationStateContext::CONTEXT_KEY
        );

        return $result;
    }
}
