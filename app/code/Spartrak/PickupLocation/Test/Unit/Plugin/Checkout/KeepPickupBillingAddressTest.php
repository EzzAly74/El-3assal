<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Test\Unit\Plugin\Checkout;

use Magento\Checkout\Model\PaymentInformationManagement;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Api\AttributeValue;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\PaymentInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use PHPUnit\Framework\TestCase;
use Spartrak\PickupLocation\Model\CustomerContact;
use Spartrak\PickupLocation\Model\PlaceholderAddress;
use Spartrak\PickupLocation\Plugin\Checkout\KeepPickupBillingAddress;

/**
 * The reported place-order failure: `Please check the billing address
 * information. "telephone" is required.` for a Google account collecting
 * from a depot.
 *
 * @covers \Spartrak\PickupLocation\Plugin\Checkout\KeepPickupBillingAddress
 * @covers \Spartrak\PickupLocation\Model\CustomerContact
 */
class KeepPickupBillingAddressTest extends TestCase
{
    private ObjectManager $objectManager;

    /**
     * `*Factory` / `*ExtensionInterface` exist only after di:compile.
     */
    public static function setUpBeforeClass(): void
    {
        spl_autoload_register(static function (string $class): void {
            $short = substr($class, (int) strrpos($class, '\\') + 1);
            $namespace = substr($class, 0, (int) strrpos($class, '\\'));

            if (str_ends_with($short, 'Factory')) {
                eval("namespace $namespace; class $short { public function create(array \$data = []) { return null; } }");
            } elseif (str_ends_with($short, 'ExtensionInterface')) {
                eval("namespace $namespace; interface $short extends \\Magento\\Framework\\Api\\ExtensionAttributesInterface {}");
            }
        });
    }

    protected function setUp(): void
    {
        $this->objectManager = new ObjectManager($this);
    }

    private function plugin(string $pickupType): KeepPickupBillingAddress
    {
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getFirstname')->willReturn('Ezz');
        $customer->method('getLastname')->willReturn('Aly');
        $customer->method('getEmail')->willReturn('ezz@example.com');
        $customer->method('getCustomAttribute')->with('phone_number')
            ->willReturn(new AttributeValue(['attribute_code' => 'phone_number', 'value' => '+201149576594']));

        $shipping = $this->address(['spartrak_pickup_type' => $pickupType]);

        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getShippingAddress', 'getCustomer'])
            ->addMethods(['getCustomerId'])
            ->getMock();
        $quote->method('getShippingAddress')->willReturn($shipping);
        $quote->method('getCustomer')->willReturn($customer);
        $quote->method('getCustomerId')->willReturn(7);

        $repository = $this->createMock(CartRepositoryInterface::class);
        $repository->method('getActive')->willReturn($quote);

        return new KeepPickupBillingAddress($repository, new PlaceholderAddress(), new CustomerContact($repository));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function address(array $data): Address
    {
        /** @var Address $address */
        $address = $this->objectManager->getObject(Address::class);
        $address->setData($data);

        return $address;
    }

    /**
     * @return array{0: mixed, 1: mixed, 2: Address|null}
     */
    private function before(KeepPickupBillingAddress $plugin, ?Address $billing): array
    {
        return $plugin->beforeSavePaymentInformationAndPlaceOrder(
            $this->createMock(PaymentInformationManagement::class),
            '5',
            $this->createMock(PaymentInterface::class),
            $billing
        );
    }

    public function testPickupBillingWithoutTelephoneGetsTheAccountPhone(): void
    {
        $billing = $this->address([
            'firstname' => 'Ezz',
            'lastname' => 'Aly',
            'street' => '14 Eltawheed st',
            'city' => 'Cairo',
            'telephone' => '',
        ]);

        [, , $result] = $this->before($this->plugin('depot'), $billing);

        self::assertSame($billing, $result, 'the address the shopper chose is kept');
        self::assertSame('+201149576594', $result->getTelephone());
        self::assertSame('14 Eltawheed st', $result->getStreetLine(1));
    }

    public function testAChosenTelephoneIsNeverReplaced(): void
    {
        $billing = $this->address(['street' => 'x', 'city' => 'Cairo', 'telephone' => '01000000000']);

        [, , $result] = $this->before($this->plugin('depot'), $billing);

        self::assertSame('01000000000', $result->getTelephone());
    }

    public function testPlaceholderIsStillDeclinedForPickup(): void
    {
        [, , $result] = $this->before($this->plugin('branch'), $this->address(['country_id' => 'EG']));

        self::assertNull($result);
    }

    public function testDeliveryOrderIsUntouched(): void
    {
        $billing = $this->address(['street' => 'x', 'city' => 'Cairo', 'telephone' => '']);

        [, , $result] = $this->before($this->plugin(''), $billing);

        self::assertSame('', $result->getTelephone());
    }
}
