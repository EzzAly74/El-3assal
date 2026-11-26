<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\SocialLogin\Controller\Google;

use Magento\Customer\ViewModel\CookieSettings;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Forward;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Stdlib\Cookie\CookieMetadataFactory;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Magento\Framework\UrlInterface;
use Psr\Log\LoggerInterface;
use Spartrak\CustomerAuth\Model\Customer\Authenticator;
use Spartrak\SocialLogin\Model\AccountResolver;
use Spartrak\SocialLogin\Model\Config;
use Spartrak\SocialLogin\Model\Google\OAuthClient;
use Spartrak\SocialLogin\Model\Google\RedirectUri;
use Spartrak\SocialLogin\Model\OAuthState;

/**
 * /social-auth/google/callback — where Google sends the shopper back.
 *
 * CSRF is the `state` check: the callback is honoured only for the attempt
 * this browser session started, once, within its lifetime (OAuthState). Every
 * failure lands the shopper back where they started with a message, and an
 * unexpected one is logged — nothing is swallowed.
 *
 * The session is started by CustomerAuth's Authenticator::startSession() —
 * a fresh session id and Magento's own customer_login event (guest cart
 * merge, etc.) — so a Google sign-in is the same event as a phone sign-in.
 *
 * THE HEADER. customer-data.js refreshes private sections (the header's
 * account chip, the minicart) only when something invalidates them: a POST
 * that sections.xml names, or an AJAX response. This sign-in is a GET
 * redirect, so neither fires and the page kept painting the cached GUEST
 * section. Its one server-side switch is the `section_data_clean` cookie —
 * a non-empty value makes customerData.init() reload every section once and
 * clear the cookie. It is written with the domain customer-data.js clears it
 * with (core's CookieSettings, web/cookie/cookie_domain): with any other
 * domain the clear would miss and every page would refetch every section.
 */
class Callback implements HttpGetActionInterface
{
    private const SECTION_RELOAD_TTL = 300;

    public function __construct(
        private readonly RequestInterface $request,
        private readonly RedirectFactory $redirectFactory,
        private readonly ForwardFactory $forwardFactory,
        private readonly ManagerInterface $messageManager,
        private readonly Config $config,
        private readonly OAuthClient $client,
        private readonly OAuthState $state,
        private readonly RedirectUri $redirectUri,
        private readonly AccountResolver $accountResolver,
        private readonly Authenticator $authenticator,
        private readonly CookieManagerInterface $cookieManager,
        private readonly CookieMetadataFactory $cookieMetadataFactory,
        private readonly CookieSettings $cookieSettings,
        private readonly UrlInterface $url,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): Redirect|Forward
    {
        if (!$this->config->isGoogleEnabled()) {
            return $this->forwardFactory->create()->forward('noroute');
        }

        $fallback = $this->state->peekReturnUrl() ?? $this->url->getUrl('', ['_secure' => true]);
        $attempt = $this->state->claim(
            AccountResolver::PROVIDER_GOOGLE,
            (string) $this->request->getParam('state')
        );

        if ($this->request->getParam('error') !== null) {
            // The shopper closed or declined Google's consent screen.
            $this->messageManager->addNoticeMessage(__('Google sign-in was cancelled.'));

            return $this->redirectFactory->create()->setUrl($fallback);
        }

        if ($attempt === null) {
            $this->messageManager->addErrorMessage(__('Your Google sign-in expired. Please try again.'));

            return $this->redirectFactory->create()->setUrl($fallback);
        }

        try {
            $identity = $this->client->fetchIdentity(
                (string) $this->request->getParam('code'),
                $this->redirectUri->get(),
                $attempt['verifier'],
                $attempt['nonce']
            );
            $customer = $this->accountResolver->resolveGoogle($identity);
            $this->authenticator->startSession($customer);
            $this->resetPrivateContent();
        } catch (LocalizedException $e) {
            $this->logger->warning('Spartrak social login: ' . $e->getLogMessage());
            $this->messageManager->addErrorMessage($e->getMessage());

            return $this->redirectFactory->create()->setUrl($attempt['return_url']);
        } catch (\Exception $e) {
            $this->logger->critical('Spartrak social login failed.', ['exception' => $e]);
            $this->messageManager->addErrorMessage(__('We could not sign you in with Google. Please try again.'));

            return $this->redirectFactory->create()->setUrl($attempt['return_url']);
        }

        return $this->redirectFactory->create()->setUrl($attempt['return_url']);
    }

    private function resetPrivateContent(): void
    {
        $metadata = $this->cookieMetadataFactory->createPublicCookieMetadata()
            ->setPath('/')
            ->setHttpOnly(false)
            ->setSecure($this->request->isSecure())
            // A safety net only: customer-data.js clears it on the next page.
            ->setDuration(self::SECTION_RELOAD_TTL);
        $domain = (string) $this->cookieSettings->getCookieDomain();

        if ($domain !== '') {
            $metadata->setDomain($domain);
        }

        // Any non-empty, non-numeric value: customer-data.js tests _.isEmpty().
        $this->cookieManager->setPublicCookie('section_data_clean', 'customer', $metadata);
    }
}
