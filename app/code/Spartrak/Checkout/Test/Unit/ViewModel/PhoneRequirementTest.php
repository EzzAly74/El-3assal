<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Checkout\Test\Unit\ViewModel;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Api\AttributeValue;
use PHPUnit\Framework\TestCase;
use Spartrak\Checkout\ViewModel\PhoneRequirement;

/**
 * @covers \Spartrak\Checkout\ViewModel\PhoneRequirement
 */
class PhoneRequirementTest extends TestCase
{
    private function requirement(bool $loggedIn, ?string $phone): PhoneRequirement
    {
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getCustomAttribute')->with('phone_number')->willReturn(
            $phone === null ? null : new AttributeValue(['attribute_code' => 'phone_number', 'value' => $phone])
        );

        $session = $this->createMock(CustomerSession::class);
        $session->method('isLoggedIn')->willReturn($loggedIn);
        $session->method('getCustomerData')->willReturn($customer);

        return new PhoneRequirement($session);
    }

    public function testAccountWithoutPhoneMustAddOne(): void
    {
        self::assertTrue($this->requirement(true, null)->isRequired());
        self::assertTrue($this->requirement(true, '  ')->isRequired());
    }

    public function testAccountWithPhoneIsNotStopped(): void
    {
        self::assertFalse($this->requirement(true, '+201000000000')->isRequired());
    }

    public function testGuestIsLeftToTheSignInPrompt(): void
    {
        self::assertFalse($this->requirement(false, null)->isRequired());
    }
}
