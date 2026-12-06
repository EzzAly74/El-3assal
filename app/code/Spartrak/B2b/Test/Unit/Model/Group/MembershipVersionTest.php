<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Test\Unit\Model\Group;

use Magento\Customer\Model\ResourceModel\Customer as CustomerResource;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use PHPUnit\Framework\TestCase;
use Spartrak\B2b\Model\Group\MembershipChange;
use Spartrak\B2b\Model\Group\MembershipVersion;

/**
 * @covers \Spartrak\B2b\Model\Group\MembershipVersion
 * @covers \Spartrak\B2b\Model\Group\MembershipChange
 */
class MembershipVersionTest extends TestCase
{
    /** @var array<string, string> */
    private array $store = [];

    public function testTheStoredTokenIsReadOnceAndHeldForTheRequest(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects(self::once())->method('load')->willReturn('abc123');
        $cache->expects(self::never())->method('save');

        $version = new MembershipVersion($cache);

        self::assertSame('abc123', $version->current());
        self::assertSame('abc123', $version->current());
    }

    public function testAMissingTokenIsIssuedAndStoredWithoutTags(): void
    {
        $version = new MembershipVersion($this->cache());

        $issued = $version->current();

        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $issued);
        self::assertSame($issued, $this->store['spartrak_customer_group_membership_version']);
    }

    public function testABumpReplacesTheToken(): void
    {
        $version = new MembershipVersion($this->cache());
        $before = $version->current();

        $after = $version->bump();

        self::assertNotSame($before, $after);
        self::assertSame($after, $version->current());
        self::assertSame($after, (new MembershipVersion($this->cache()))->current());
    }

    public function testAChangeOutsideATransactionRenewsAtOnce(): void
    {
        $version = new MembershipVersion($this->cache());
        $before = $version->current();

        (new MembershipChange($this->resource(0, $callbacks), $version))->record();

        self::assertSame([], $callbacks);
        self::assertNotSame($before, $version->current());
    }

    public function testAChangeInsideATransactionRenewsOnceAfterCommit(): void
    {
        $version = new MembershipVersion($this->cache());
        $before = $version->current();
        $change = new MembershipChange($this->resource(1, $callbacks), $version);

        $change->record();
        $change->record();

        self::assertSame($before, $version->current(), 'not before the commit');
        self::assertCount(1, $callbacks, 'one renewal for the whole transaction');

        $callbacks[0]();

        self::assertNotSame($before, $version->current());
    }

    private function cache(): CacheInterface
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturnCallback(fn (string $id) => $this->store[$id] ?? false);
        $cache->method('save')->willReturnCallback(
            function (string $data, string $id, array $tags, $lifetime): bool {
                self::assertSame([], $tags, 'untagged: cache:clean must not drop it');
                self::assertGreaterThan(86400, $lifetime);
                $this->store[$id] = $data;

                return true;
            }
        );

        return $cache;
    }

    /**
     * @param callable[]|null $callbacks filled with what is registered for commit
     */
    private function resource(int $transactionLevel, ?array &$callbacks): CustomerResource
    {
        $callbacks = [];
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('getTransactionLevel')->willReturn($transactionLevel);

        $resource = $this->createMock(CustomerResource::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('addCommitCallback')->willReturnCallback(
            function (callable $callback) use (&$callbacks, $resource) {
                $callbacks[] = $callback;

                return $resource;
            }
        );

        return $resource;
    }
}
