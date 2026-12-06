<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Test\Unit\Observer;

use Magento\Customer\Model\Customer;
use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use PHPUnit\Framework\TestCase;
use Spartrak\B2b\Model\Group\MembershipChange;
use Spartrak\B2b\Observer\BumpMembershipVersion;

/**
 * @covers \Spartrak\B2b\Observer\BumpMembershipVersion
 */
class BumpMembershipVersionTest extends TestCase
{
    public function testAnApprovalThatMovesTheGroupIsRecorded(): void
    {
        self::assertSame(1, $this->recordsFor($this->customer('1', 5)));
    }

    public function testASaveThatKeepsTheGroupIsNot(): void
    {
        self::assertSame(0, $this->recordsFor($this->customer('5', 5)));
    }

    public function testANewAccountIsNot(): void
    {
        self::assertSame(0, $this->recordsFor($this->customer(null, 1)));
    }

    public function testSomethingOtherThanACustomerIsIgnored(): void
    {
        self::assertSame(0, $this->recordsFor(new DataObject(['group_id' => 5])));
    }

    private function customer(?string $before, int $after): Customer
    {
        // The real model without its constructor: only data accessors are used.
        /** @var Customer $customer */
        $customer = (new \ReflectionClass(Customer::class))->newInstanceWithoutConstructor();

        if ($before !== null) {
            $customer->setOrigData('group_id', $before);
        }

        $customer->setData('group_id', $after);

        return $customer;
    }

    private function recordsFor(object $saved): int
    {
        $change = $this->createMock(MembershipChange::class);
        $records = 0;
        $change->method('record')->willReturnCallback(function () use (&$records): void {
            $records++;
        });

        (new BumpMembershipVersion($change))->execute(
            new Observer(['event' => new Event(['data_object' => $saved])])
        );

        return $records;
    }
}
