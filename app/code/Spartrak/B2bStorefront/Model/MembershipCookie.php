<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Model;

use Magento\Framework\App\PageCache\Version as PrivateContentVersion;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Session\Config\ConfigInterface as SessionConfig;
use Magento\Framework\Stdlib\Cookie\CookieMetadata;
use Magento\Framework\Stdlib\Cookie\CookieMetadataFactory;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Spartrak\B2b\Model\Group\MembershipVersion;

/**
 * The browser's half of "is this shopper's customer group out of date?"
 *
 * Spartrak_B2b renews one membership token whenever any customer changes
 * group (Model\Group\MembershipVersion). This cookie holds the token the
 * browser was last served under, beside Magento's `X-Magento-Vary` cookie —
 * which records the group itself and chooses the browser's copy of a cached
 * page. While the two tokens match, that vary cookie can be trusted and
 * nothing here costs more than one cache read. When they differ:
 *
 *   1. Plugin\PageCache\RenderStaleMembership — the page is rendered rather
 *      than taken from the full-page cache, so a page cached for the old
 *      group is never handed out;
 *   2. Plugin\SyncCustomerGroup — the session is compared with the customer
 *      record, and moved to the new group (and the cart re-priced) if it
 *      changed;
 *   3. Plugin\RenewMembershipCookie — the response renews this cookie, right
 *      after Magento writes the new vary cookie, and when the group did
 *      change also renews `private_content_version`, which makes
 *      customer-data.js reload the mini cart and the other private sections.
 *
 * Only browsers that carry a vary cookie are ever compared: a guest who has
 * changed nothing about their context has no such cookie and shares the one
 * cached copy of every page, before and after.
 *
 * Shared (one instance per request), so the three plugins see the same
 * state: whether this response came from the page cache, and whether the
 * group changed.
 */
class MembershipCookie
{
    public const NAME = 'spartrak_membership';

    private bool $servedFromCache = false;

    private bool $groupChanged = false;

    public function __construct(
        private readonly MembershipVersion $membershipVersion,
        private readonly CookieManagerInterface $cookieManager,
        private readonly CookieMetadataFactory $cookieMetadataFactory,
        private readonly SessionConfig $sessionConfig,
        private readonly HttpRequest $request
    ) {
    }

    /**
     * Whether this browser's cached pages may belong to an older group. A
     * browser without a vary cookie has no group-specific pages to be wrong.
     */
    public function isStale(): bool
    {
        return $this->hasVaryCookie() && !$this->isCurrent();
    }

    /**
     * Whether the token this browser carries is the current one.
     */
    public function isCurrent(): bool
    {
        return $this->cookieManager->getCookie(self::NAME) === $this->membershipVersion->current();
    }

    public function markServedFromCache(): void
    {
        $this->servedFromCache = true;
    }

    public function markGroupChanged(): void
    {
        $this->groupChanged = true;
    }

    /**
     * Mirrors Response\Http::sendVary(), which has just run: where Magento
     * wrote a vary cookie this writes the current token beside it, where
     * Magento dropped the vary cookie this drops the token too.
     *
     * A page served from the full-page cache is skipped: it was only served
     * because the token already matched (or there was no vary cookie at all),
     * and the request's own HTTP context, which decides here, is never built
     * for a cached page.
     */
    public function renew(?string $varyString): void
    {
        if ($this->servedFromCache) {
            return;
        }

        if ($varyString) {
            $this->cookieManager->setSensitiveCookie(
                self::NAME,
                $this->membershipVersion->current(),
                $this->cookieMetadataFactory->createSensitiveCookieMetadata([
                    CookieMetadata::KEY_DURATION => $this->sessionConfig->getCookieLifetime(),
                    CookieMetadata::KEY_SAME_SITE => 'Lax',
                ])->setPath('/')
            );
        } elseif ($this->cookieManager->getCookie(self::NAME) !== null) {
            $this->cookieManager->deleteCookie(
                self::NAME,
                $this->cookieMetadataFactory->createSensitiveCookieMetadata()->setPath('/')
            );
        }

        if ($this->groupChanged) {
            $this->renewPrivateContentVersion();
        }
    }

    /**
     * The cookie customer-data.js compares with its own copy: a new value
     * reloads every private section, so the mini cart shows the prices the
     * cart was just re-totalled at. Same name and metadata as Magento's own
     * PageCache\Version, which only renews it on POST requests.
     */
    private function renewPrivateContentVersion(): void
    {
        $this->cookieManager->setPublicCookie(
            PrivateContentVersion::COOKIE_NAME,
            bin2hex(random_bytes(16)),
            $this->cookieMetadataFactory->createPublicCookieMetadata()
                ->setDuration(PrivateContentVersion::COOKIE_PERIOD)
                ->setPath('/')
                ->setSecure($this->request->isSecure())
                ->setHttpOnly(false)
                ->setSameSite('Lax')
        );
    }

    private function hasVaryCookie(): bool
    {
        return (string) $this->cookieManager->getCookie(HttpResponse::COOKIE_VARY_STRING) !== '';
    }
}
