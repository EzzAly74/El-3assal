<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\SocialLogin\ViewModel;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Spartrak\SocialLogin\Model\Config;

/**
 * Feeds the login modal's "Continue with Google" button.
 *
 * Safe on a full-page-cached block: both answers are per store view, which
 * the page cache already varies by, and neither depends on the shopper.
 */
class GoogleSignIn implements ArgumentInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly UrlInterface $url
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->config->isGoogleEnabled();
    }

    public function getStartUrl(): string
    {
        return $this->url->getUrl('social-auth/google/start', ['_secure' => true]);
    }
}
