<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\SocialLogin\Controller\Google;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Response\RedirectInterface;
use Magento\Framework\Controller\Result\Forward;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\UrlInterface;
use Spartrak\SocialLogin\Model\AccountResolver;
use Spartrak\SocialLogin\Model\Config;
use Spartrak\SocialLogin\Model\Google\OAuthClient;
use Spartrak\SocialLogin\Model\Google\RedirectUri;
use Spartrak\SocialLogin\Model\OAuthState;

/**
 * /social-auth/google/start — the login modal's "Continue with Google".
 *
 * Opens a sign-in attempt (OAuthState) and sends the browser to Google. The
 * page the shopper was on is where they come back to, taken from the Referer
 * by Magento's RedirectInterface, which accepts only this store's own URLs
 * (no open redirect).
 */
class Start implements HttpGetActionInterface
{
    public function __construct(
        private readonly RedirectInterface $redirect,
        private readonly RedirectFactory $redirectFactory,
        private readonly ForwardFactory $forwardFactory,
        private readonly CustomerSession $customerSession,
        private readonly Config $config,
        private readonly OAuthClient $client,
        private readonly OAuthState $state,
        private readonly RedirectUri $redirectUri,
        private readonly UrlInterface $url
    ) {
    }

    public function execute(): Redirect|Forward
    {
        if (!$this->config->isGoogleEnabled()) {
            return $this->forwardFactory->create()->forward('noroute');
        }

        if ($this->customerSession->isLoggedIn()) {
            return $this->redirectFactory->create()->setPath('customer/account');
        }

        $attempt = $this->state->begin(AccountResolver::PROVIDER_GOOGLE, $this->returnUrl());

        return $this->redirectFactory->create()->setUrl($this->client->getAuthorizationUrl(
            $this->redirectUri->get(),
            $attempt['state'],
            $attempt['challenge'],
            $attempt['nonce']
        ));
    }

    private function returnUrl(): string
    {
        // Magento's own referer handling: only a URL of this store is
        // accepted, anything else falls back to the home page.
        return (string) $this->redirect->getRedirectUrl($this->url->getUrl('', ['_secure' => true]));
    }
}
