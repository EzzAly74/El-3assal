<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\ViewModel;

use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Spartrak\B2bStorefront\Plugin\ApplicationStateContext;

/**
 * The "انضم كموزع أو كشركة" entry points: the desktop header button
 * (Figma 1618:51482) and the Join link in the sign-in and sign-up popups
 * (Join Link 1580:35189).
 *
 * CACHE-SAFE BY CONSTRUCTION: the header is a full-page-cached block, so the
 * session must never be read here. The HTTP context IS what the page cache
 * varies on, and Plugin\ApplicationStateContext puts the one fact this needs
 * into it — the same reason Spartrak_CustomerAuth's CustomerState reads
 * HttpContext and not the session.
 */
class JoinEntry implements ArgumentInterface
{
    public function __construct(
        private readonly HttpContext $httpContext,
        private readonly UrlInterface $url
    ) {
    }

    /**
     * Figma: shown to guests and retail shoppers (a draft included — it is how
     * they get back to the wizard); gone once an application is submitted or
     * the shopper is in a business group (Model\ApplicationState::hasJoined()).
     */
    public function isVisible(): bool
    {
        return !$this->httpContext->getValue(ApplicationStateContext::CONTEXT_KEY);
    }

    public function getUrl(): string
    {
        return $this->url->getUrl('business/join');
    }
}
