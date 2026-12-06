<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Test\Unit\Plugin\SalesRule;

use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\SalesRule\Model\Rule;
use Magento\SalesRule\Model\Utility;
use PHPUnit\Framework\TestCase;
use Spartrak\Rfq\Model\ResourceModel\Request as RequestResource;
use Spartrak\Rfq\Plugin\SalesRule\CustomerCouponGuard;

/**
 * «لحسابك بس» (Figma D4): a quotation's coupon works for its own customer
 * only. Real Rule, Address and Quote models; only the database lookup is a
 * stub.
 *
 * @covers \Spartrak\Rfq\Plugin\SalesRule\CustomerCouponGuard
 */
class CustomerCouponGuardTest extends TestCase
{
    private const RULE = 31;
    private const OWNER = 7;

    public function testTheOwnerCanUseTheCoupon(): void
    {
        self::assertTrue($this->guard()->afterCanProcessRule($this->utility(), true, $this->rule(), $this->address(self::OWNER)));
    }

    public function testAnotherCustomerIsRefused(): void
    {
        self::assertFalse($this->guard()->afterCanProcessRule($this->utility(), true, $this->rule(), $this->address(99)));
    }

    public function testAGuestIsRefused(): void
    {
        self::assertFalse($this->guard()->afterCanProcessRule($this->utility(), true, $this->rule(), $this->address(null)));
    }

    public function testARuleCoreAlreadyRefusedStaysRefused(): void
    {
        self::assertFalse($this->guard()->afterCanProcessRule($this->utility(), false, $this->rule(), $this->address(self::OWNER)));
    }

    public function testACouponThatIsNoQuotationsIsLeftAlone(): void
    {
        self::assertTrue($this->guard(null)->afterCanProcessRule($this->utility(), true, $this->rule(), $this->address(99)));
    }

    public function testAnAutomaticRuleIsNeverLookedUp(): void
    {
        $requests = $this->createMock(RequestResource::class);
        $requests->expects(self::never())->method('customerForCouponRule');

        $rule = $this->rule();
        $rule->setData('coupon_type', Rule::COUPON_TYPE_NO_COUPON);

        self::assertTrue((new CustomerCouponGuard($requests))->afterCanProcessRule($this->utility(), true, $rule, $this->address(99)));
    }

    public function testTheOwnerIsLookedUpOncePerRule(): void
    {
        $requests = $this->createMock(RequestResource::class);
        $requests->expects(self::once())->method('customerForCouponRule')->with(self::RULE)->willReturn(self::OWNER);
        $guard = new CustomerCouponGuard($requests);

        $guard->afterCanProcessRule($this->utility(), true, $this->rule(), $this->address(self::OWNER));
        $guard->afterCanProcessRule($this->utility(), true, $this->rule(), $this->address(self::OWNER));
    }

    private function guard(?int $owner = self::OWNER): CustomerCouponGuard
    {
        $requests = $this->createMock(RequestResource::class);
        $requests->method('customerForCouponRule')->willReturn($owner);

        return new CustomerCouponGuard($requests);
    }

    private function utility(): Utility
    {
        return $this->createMock(Utility::class);
    }

    private function rule(): Rule
    {
        /** @var Rule $rule */
        $rule = (new \ReflectionClass(Rule::class))->newInstanceWithoutConstructor();
        $rule->setData(['rule_id' => self::RULE, 'coupon_type' => Rule::COUPON_TYPE_SPECIFIC, 'use_auto_generation' => 0]);
        $rule->setIdFieldName('rule_id');

        return $rule;
    }

    private function address(?int $customerId): Address
    {
        /** @var Quote $quote */
        $quote = (new \ReflectionClass(Quote::class))->newInstanceWithoutConstructor();
        $quote->setData('customer_id', $customerId);

        /** @var Address $address */
        $address = (new \ReflectionClass(Address::class))->newInstanceWithoutConstructor();
        $address->setQuote($quote);

        return $address;
    }
}
