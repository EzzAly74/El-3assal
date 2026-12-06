<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Test\Unit\Model\Group;

use Magento\Customer\Api\Data\GroupInterface;
use Magento\Customer\Api\GroupManagementInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\ApplicationStatus;
use Spartrak\B2b\Model\Group\BaseGroups;
use Spartrak\B2b\Model\Group\GroupResolver;
use Spartrak\B2b\Model\Group\ManagedGroups;
use Spartrak\B2b\Model\Group\TierGroupResolverInterface;

/**
 * The derivation table from the module README, asserted line by line. Every
 * one of these rows decides what a customer pays.
 *
 * @covers \Spartrak\B2b\Model\Group\GroupResolver
 */
class GroupResolverTest extends TestCase
{
    private const RETAIL_GROUP_ID = 1;
    private const DISTRIBUTOR_GROUP_ID = 5;
    private const GOLD_DISTRIBUTOR_GROUP_ID = 9;

    private BaseGroups&MockObject $baseGroups;

    private TierGroupResolverInterface&MockObject $tierGroups;

    private GroupResolver $resolver;

    private ManagedGroups&MockObject $managedGroups;

    protected function setUp(): void
    {
        $this->baseGroups = $this->createMock(BaseGroups::class);
        $this->tierGroups = $this->createMock(TierGroupResolverInterface::class);
        $this->managedGroups = $this->createMock(ManagedGroups::class);

        $retailGroup = $this->createMock(GroupInterface::class);
        $retailGroup->method('getId')->willReturn(self::RETAIL_GROUP_ID);

        $groupManagement = $this->createMock(GroupManagementInterface::class);
        $groupManagement->method('getDefaultGroup')->willReturn($retailGroup);

        $this->resolver = new GroupResolver(
            $this->baseGroups,
            $this->tierGroups,
            $groupManagement,
            $this->createMock(LoggerInterface::class),
            $this->managedGroups
        );
    }

    public function testARetailShoppersGroupIsNeverTouched(): void
    {
        $this->baseGroups->expects(self::never())->method('idFor');

        self::assertNull($this->resolver->resolve(null, null, 42, 1));
        self::assertNull($this->resolver->resolve('', null, 42, 1));
    }

    /**
     * A value that is not one of the two audiences is not a business account.
     * Reading it as one would be how a typo in an import hands somebody
     * distributor prices.
     */
    public function testAnUnrecognisedAccountTypeIsTreatedAsRetail(): void
    {
        self::assertNull($this->resolver->resolve('wholesaler', ApplicationStatus::APPROVED, 42, 1));
    }

    /**
     * @dataProvider unapprovedStatuses
     */
    public function testAnApplicantWhoIsNotApprovedShopsAtRetail(?string $status): void
    {
        $this->baseGroups->expects(self::never())->method('idFor');

        self::assertSame(
            self::RETAIL_GROUP_ID,
            $this->resolver->resolve(AccountType::DISTRIBUTOR, $status, 42, 1)
        );
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function unapprovedStatuses(): array
    {
        return [
            'pending' => [ApplicationStatus::PENDING],
            'rejected' => [ApplicationStatus::REJECTED],
            'never set' => [null],
        ];
    }

    public function testAnApprovedApplicantWithoutATierGetsTheBaseGroup(): void
    {
        $this->tierGroups->method('resolveGroupId')->willReturn(null);
        $this->baseGroups->method('idFor')
            ->with(AccountType::DISTRIBUTOR)
            ->willReturn(self::DISTRIBUTOR_GROUP_ID);

        self::assertSame(
            self::DISTRIBUTOR_GROUP_ID,
            $this->resolver->resolve(AccountType::DISTRIBUTOR, ApplicationStatus::APPROVED, 42, 1)
        );
    }

    public function testATierOverridesTheBaseGroup(): void
    {
        $this->tierGroups->method('resolveGroupId')
            ->with(42, AccountType::DISTRIBUTOR)
            ->willReturn(self::GOLD_DISTRIBUTOR_GROUP_ID);
        $this->baseGroups->expects(self::never())->method('idFor');

        self::assertSame(
            self::GOLD_DISTRIBUTOR_GROUP_ID,
            $this->resolver->resolve(AccountType::DISTRIBUTOR, ApplicationStatus::APPROVED, 42, 1)
        );
    }

    /**
     * An account being created has no id, so there is nothing to look a tier
     * up by. Asking anyway would mean a tier lookup on every registration.
     */
    public function testANewAccountIsNotAskedAboutTiers(): void
    {
        $this->tierGroups->expects(self::never())->method('resolveGroupId');
        $this->baseGroups->method('idFor')->willReturn(self::DISTRIBUTOR_GROUP_ID);

        self::assertSame(
            self::DISTRIBUTOR_GROUP_ID,
            $this->resolver->resolve(AccountType::DISTRIBUTOR, ApplicationStatus::APPROVED, null, 1)
        );
    }

    /**
     * A cancelled business account: no type any more, still in "B2B
     * Distributor". Keeping that group would keep business prices.
     */
    public function testACustomerWithNoTypeInAManagedGroupGoesBackToRetail(): void
    {
        $this->managedGroups->method('codeOf')->with(self::DISTRIBUTOR_GROUP_ID)->willReturn('B2B Distributor');

        self::assertSame(
            self::RETAIL_GROUP_ID,
            $this->resolver->retailFallback(self::DISTRIBUTOR_GROUP_ID, 1)
        );
    }

    public function testATierGroupIsManagedToo(): void
    {
        $this->managedGroups->method('codeOf')->willReturn('B2B Distributor - Gold');

        self::assertSame(
            self::RETAIL_GROUP_ID,
            $this->resolver->retailFallback(self::GOLD_DISTRIBUTOR_GROUP_ID, 1)
        );
    }

    /**
     * A group an admin chose by hand (wholesale, staff) is never overridden.
     */
    public function testACustomerWithNoTypeInAnUnmanagedGroupIsLeftAlone(): void
    {
        $this->managedGroups->method('codeOf')->willReturn('Wholesale');

        self::assertNull($this->resolver->retailFallback(3, 1));
    }
}
