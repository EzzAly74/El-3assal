<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\SocialLogin\Model\Google;

use Magento\Framework\UrlInterface;

/**
 * The redirect URI, built the same way by Start and Callback: Google refuses
 * a code exchange whose redirect_uri differs by even a character from the one
 * the attempt began with. It is this store view's URL, so each store view's
 * callback is registered in Google Cloud Console (see system.xml).
 */
class RedirectUri
{
    public function __construct(
        private readonly UrlInterface $url
    ) {
    }

    public function get(): string
    {
        return $this->url->getUrl('social-auth/google/callback', ['_secure' => true, '_nosid' => true]);
    }
}
