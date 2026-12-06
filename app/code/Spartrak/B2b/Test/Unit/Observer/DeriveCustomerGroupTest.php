<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Test\Unit\Observer;

use Magento\Customer\Model\Customer;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\ApplicationStatus;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\B2b\Model\Group\GroupResolver;
use Spartrak\B2b\Observer\DeriveCustomerGroup;

/**
 * @covers \Spartrak\B2b\Observer\DeriveCustomerGroup
 */
class DeriveCustomerGroupTest extends TestCase
{
    private GroupResolver&MockObject $groupResolver;

    private LoggerInterface&MockObject $logger;

    private DeriveCustomerGroup $observer;

    protected function setUp(): void
    {
        $this->groupResolver = $this->createMock(GroupResolver::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->observer = new DeriveCustomerGroup($this->groupResolver, $this->logger);
    }

    public function testABusinessCustomerIsMovedIntoTheDerivedGroup(): void
    {
        $customer = $this->customer([
            Attributes::ACCOUNT_TYPE => AccountType::COMPANY,
            Attributes::STATUS => ApplicationStatus::APPROVED,
            'group_id' => 1,
        ]);

        $this->groupResolver->method('resolve')->willReturn(7);

        $customer->expects(self::once())->method('setGroupId')->with(7);

        $this->observer->execute($this->observerFor($customer));
    }

    /**
     * A save that carries no account type is a retail customer, or a partial
     * save of a business one. Either way the group must be left exactly as it
     * is — the failure direction has to be "keeps the group they had", never
     * "silently demoted".
     */
    public function testACustomerWithNoAccountTypeIsNotTouched(): void
    {
        $customer = $this->customer(['group_id' => 1]);

        $this->groupResolver->expects(self::never())->method('resolve');
        $customer->expects(self::never())->method('setGroupId');

        $this->observer->execute($this->observerFor($customer));
    }

    /**
     * The type was cleared on this record (a cancelled business account):
     * the resolver decides whether the group it still sits in must go.
     */
    public function testAClearedAccountTypeAsksForTheRetailFallback(): void
    {
        $customer = $this->customer([Attributes::ACCOUNT_TYPE => '', 'group_id' => 5]);

        $this->groupResolver->expects(self::once())->method('retailFallback')->with(5, 1)->willReturn(1);
        $customer->expects(self::once())->method('setGroupId')->with(1);

        $this->observer->execute($this->observerFor($customer));
    }

    /**
     * A partial save that does not carry the type at all is not asked about:
     * it must never demote anybody.
     */
    public function testAPartialSaveWithoutTheTypeIsNotAskedAboutTheFallback(): void
    {
        $customer = $this->customer(['group_id' => 5]);

        $this->groupResolver->expects(self::never())->method('retailFallback');
        $customer->expects(self::never())->method('setGroupId');

        $this->observer->execute($this->observerFor($customer));
    }

    public function testACustomerAlreadyInTheRightGroupIsNotRewritten(): void
    {
        $customer = $this->customer([
            Attributes::ACCOUNT_TYPE => AccountType::DISTRIBUTOR,
            Attributes::STATUS => ApplicationStatus::APPROVED,
            'group_id' => 7,
        ]);

        $this->groupResolver->method('resolve')->willReturn(7);

        $customer->expects(self::never())->method('setGroupId');

        $this->observer->execute($this->observerFor($customer));
    }

    /**
     * A customer must still be storable when the group cannot be worked out.
     * Refusing the save would turn a configuration problem into "nobody can
     * edit this customer at all".
     */
    public function testAFailedDerivationIsLoggedAndTheSaveContinues(): void
    {
        $customer = $this->customer([
            Attributes::ACCOUNT_TYPE => AccountType::COMPANY,
            'group_id' => 1,
        ]);

        $this->groupResolver->method('resolve')
            ->willThrowException(new LocalizedException(__('no such group')));

        $this->logger->expects(self::once())->method('error');
        $customer->expects(self::never())->method('setGroupId');

        $this->observer->execute($this->observerFor($customer));
    }

    public function testAnEventCarryingSomethingOtherThanACustomerIsIgnored(): void
    {
        $this->groupResolver->expects(self::never())->method('resolve');

        $this->observer->execute($this->observerFor(null));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function customer(array $data): Customer&MockObject
    {
        // getStoreId() and setGroupId() are magic accessors on the customer
        // model — DataObject::__call, not declared methods — so PHPUnit has to
        // be told to add them rather than replace them.
        $customer = $this->getMockBuilder(Customer::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getData', 'hasData', 'getId', 'getGroupId'])
            ->addMethods(['getStoreId', 'setGroupId'])
            ->getMock();

        $customer->method('getData')->willReturnCallback(
            static fn (string $key) => $data[$key] ?? null
        );
        $customer->method('hasData')->willReturnCallback(
            static fn (string $key): bool => array_key_exists($key, $data)
        );
        $customer->method('getId')->willReturn(42);
        $customer->method('getStoreId')->willReturn(1);
        $customer->method('getGroupId')->willReturn($data['group_id'] ?? null);

        return $customer;
    }

    /**
     * `getDataObject()` is a magic accessor on Event — DataObject::__call,
     * not a declared method — so PHPUnit has to be told to ADD it. Stubbing
     * it through createMock() raises MethodCannotBeConfiguredException, the
     * same trap customer() sidesteps above for setGroupId().
     */
    private function observerFor(?Customer $customer): Observer
    {
        $event = $this->getMockBuilder(Event::class)
            ->disableOriginalConstructor()
            ->addMethods(['getDataObject'])
            ->getMock();
        $event->method('getDataObject')->willReturn($customer);

        $observer = $this->createMock(Observer::class);
        $observer->method('getEvent')->willReturn($event);

        return $observer;
    }
}
