<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Test\Unit\Model;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\PageCache\Version as PrivateContentVersion;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Session\Config\ConfigInterface as SessionConfig;
use Magento\Framework\Stdlib\Cookie\CookieMetadataFactory;
use Magento\Framework\Stdlib\Cookie\PublicCookieMetadata;
use Magento\Framework\Stdlib\Cookie\SensitiveCookieMetadata;
use Magento\Framework\Stdlib\CookieManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\Group\MembershipVersion;
use Spartrak\B2bStorefront\Model\GroupChangeSync;
use Spartrak\B2bStorefront\Model\MembershipCookie;
use Spartrak\B2bStorefront\Plugin\PageCache\RenderStaleMembership;
use Spartrak\B2bStorefront\Plugin\SyncCustomerGroup;

/**
 * The reported journey (2026-12-06): a distributor is approved while signed
 * in, and their next page view, not their next sign-in, shows B2B prices.
 *
 * Real MembershipCookie, MembershipVersion and plugins; the cookie jar, the
 * cache and the customer record are stand-ins.
 *
 * @covers \Spartrak\B2bStorefront\Model\MembershipCookie
 * @covers \Spartrak\B2bStorefront\Plugin\PageCache\RenderStaleMembership
 * @covers \Spartrak\B2bStorefront\Plugin\SyncCustomerGroup
 */
class MembershipCookieTest extends TestCase
{
    private const TOKEN = 'b2b0token0000001';
    private const OLD_TOKEN = 'old0token0000000';
    private const RETAIL = 1;
    private const DISTRIBUTOR = 5;
    private const VARY = 'X-Magento-Vary';

    /** @var array<string, string> what the browser sends */
    private array $jar = [];

    /** @var array<string, string|null> what the response sets (null: deleted) */
    private array $sent = [];

    public function testAGuestWithoutAVaryCookieIsNeverStale(): void
    {
        self::assertFalse($this->cookie()->isStale());
    }

    public function testABrowserWithTheCurrentTokenIsServedFromTheCache(): void
    {
        $this->jar = [self::VARY => 'v', MembershipCookie::NAME => self::TOKEN];
        $cookie = $this->cookie();

        $response = $this->createMock(HttpResponse::class);
        $served = (new RenderStaleMembership($cookie))->aroundLoad(
            $this->createMock(Kernel::class),
            static fn () => $response
        );

        self::assertSame($response, $served);

        // A cached page carries no HTTP context of this request: nothing is
        // renewed, and above all the token is not deleted.
        $cookie->renew(null);
        self::assertSame([], $this->sent);
    }

    public function testAnApprovedDistributorGetsAFreshPageAndTheNewGroup(): void
    {
        // Signed in before the approval: the retail group's vary cookie, old token.
        $this->jar = [self::VARY => 'retail', MembershipCookie::NAME => self::OLD_TOKEN];
        $cookie = $this->cookie();

        $lookups = 0;
        $served = (new RenderStaleMembership($cookie))->aroundLoad(
            $this->createMock(Kernel::class),
            function () use (&$lookups) {
                $lookups++;

                return $this->createMock(HttpResponse::class);
            }
        );

        self::assertFalse($served, 'the page cached for the retail group is not handed out');
        self::assertSame(0, $lookups);

        $sync = $this->createMock(GroupChangeSync::class);
        $sync->expects(self::once())->method('apply');

        $this->syncPlugin($cookie, $this->session(self::RETAIL), $sync, self::DISTRIBUTOR)
            ->beforeExecute($this->createMock(ActionInterface::class));

        $cookie->renew('distributor-vary');

        self::assertSame(self::TOKEN, $this->sent[MembershipCookie::NAME]);
        self::assertArrayHasKey(PrivateContentVersion::COOKIE_NAME, $this->sent, 'the mini cart reloads');
    }

    public function testAStaleTokenWithAnUnchangedGroupOnlyRenewsTheToken(): void
    {
        $this->jar = [self::VARY => 'v', MembershipCookie::NAME => self::OLD_TOKEN];
        $cookie = $this->cookie();

        $sync = $this->createMock(GroupChangeSync::class);
        $sync->expects(self::never())->method('apply');

        $this->syncPlugin($cookie, $this->session(self::DISTRIBUTOR), $sync, self::DISTRIBUTOR)
            ->beforeExecute($this->createMock(ActionInterface::class));
        $cookie->renew('v');

        self::assertSame([MembershipCookie::NAME => self::TOKEN], $this->sent);
    }

    public function testACurrentTokenSkipsTheCustomerRead(): void
    {
        $this->jar = [self::VARY => 'v', MembershipCookie::NAME => self::TOKEN];

        $repository = $this->createMock(CustomerRepositoryInterface::class);
        $repository->expects(self::never())->method('getById');

        (new SyncCustomerGroup(
            $this->session(self::DISTRIBUTOR),
            $repository,
            $this->createMock(GroupChangeSync::class),
            $this->cookie(),
            $this->createMock(LoggerInterface::class)
        ))->beforeExecute($this->createMock(ActionInterface::class));
    }

    public function testSigningOutDropsTheTokenWithTheVaryCookie(): void
    {
        $this->jar = [MembershipCookie::NAME => self::TOKEN];

        $this->cookie()->renew(null);

        self::assertSame([MembershipCookie::NAME => null], $this->sent);
    }

    private function cookie(): MembershipCookie
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturn(self::TOKEN);

        $manager = $this->createMock(CookieManagerInterface::class);
        $manager->method('getCookie')->willReturnCallback(
            fn (string $name, $default = null) => $this->jar[$name] ?? $default
        );
        $record = function (string $name, string $value): void {
            $this->sent[$name] = $value;
        };
        $manager->method('setSensitiveCookie')->willReturnCallback($record);
        $manager->method('setPublicCookie')->willReturnCallback($record);
        $manager->method('deleteCookie')->willReturnCallback(
            function (string $name): void {
                $this->sent[$name] = null;
            }
        );

        $sensitive = $this->createMock(SensitiveCookieMetadata::class);
        $sensitive->method('setPath')->willReturnSelf();
        $public = $this->createMock(PublicCookieMetadata::class);
        foreach (['setDuration', 'setPath', 'setSecure', 'setHttpOnly', 'setSameSite'] as $setter) {
            $public->method($setter)->willReturnSelf();
        }
        $metadata = $this->createMock(CookieMetadataFactory::class);
        $metadata->method('createSensitiveCookieMetadata')->willReturn($sensitive);
        $metadata->method('createPublicCookieMetadata')->willReturn($public);

        return new MembershipCookie(
            new MembershipVersion($cache),
            $manager,
            $metadata,
            $this->createMock(SessionConfig::class),
            $this->createMock(HttpRequest::class)
        );
    }

    private function session(int $groupId): CustomerSession
    {
        $session = $this->createMock(CustomerSession::class);
        $session->method('getCustomerId')->willReturn(7);
        $session->method('getCustomerGroupId')->willReturn($groupId);

        return $session;
    }

    private function syncPlugin(
        MembershipCookie $cookie,
        CustomerSession $session,
        GroupChangeSync $sync,
        int $recordGroup
    ): SyncCustomerGroup {
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getGroupId')->willReturn($recordGroup);
        $repository = $this->createMock(CustomerRepositoryInterface::class);
        $repository->method('getById')->with(7)->willReturn($customer);

        return new SyncCustomerGroup(
            $session,
            $repository,
            $sync,
            $cookie,
            $this->createMock(LoggerInterface::class)
        );
    }
}
