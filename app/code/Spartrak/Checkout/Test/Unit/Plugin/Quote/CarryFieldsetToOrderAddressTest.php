<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Checkout\Test\Unit\Plugin\Quote;

use Magento\Framework\Api\DataObjectHelper;
use Magento\Framework\Api\ExtensionAttribute\JoinProcessorInterface;
use Magento\Framework\DataObject\Copy;
use Magento\Framework\DataObject\Copy\Config as FieldsetConfig;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Quote\Api\Data\AddressExtensionInterface;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\ToOrderAddress;
use Magento\Sales\Api\Data\OrderAddressExtensionInterface;
use Magento\Sales\Model\Order\Address as OrderAddress;
use Magento\Sales\Model\Order\AddressRepository;
use PHPUnit\Framework\TestCase;
use Spartrak\Checkout\Plugin\Quote\CarryFieldsetToOrderAddress;

/**
 * Runs core's REAL converter (ToOrderAddress + DataObjectHelper + Copy) over a
 * real quote address into a real order address, with the fieldset this store
 * declares — the path that lost the custom depot's name.
 *
 * @covers \Spartrak\Checkout\Plugin\Quote\CarryFieldsetToOrderAddress
 */
class CarryFieldsetToOrderAddressTest extends TestCase
{
    private const FIELDS = [
        'firstname' => ['to_order_address' => '*'],
        'street' => ['to_order_address' => '*'],
        'city' => ['to_order_address' => '*'],
        'spartrak_pickup_type' => ['to_order_address' => '*'],
        'spartrak_pickup_id' => ['to_order_address' => '*'],
        'spartrak_pickup_name' => ['to_order_address' => '*'],
        'spartrak_pickup_address' => ['to_order_address' => '*'],
        'spartrak_pickup_custom' => ['to_order_address' => '*'],
        'additional_phone' => ['to_order_address' => '*'],
    ];

    private ToOrderAddress $converter;
    private Copy $copy;
    private Address $quoteAddress;

    /**
     * `*Factory` and `*ExtensionInterface` classes only exist after
     * setup:di:compile; stub the ones the real models type-hint.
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
        $objectManager = new ObjectManager($this);

        $fieldsetConfig = $this->createMock(FieldsetConfig::class);
        $fieldsetConfig->method('getFieldset')->willReturn(self::FIELDS);
        $this->copy = $objectManager->getObject(Copy::class, ['fieldsetConfig' => $fieldsetConfig]);

        $repository = $this->createMock(AddressRepository::class);
        $repository->method('create')->willReturnCallback(function () use ($objectManager): OrderAddress {
            $orderAddress = $objectManager->getObject(OrderAddress::class);
            $orderAddress->setExtensionAttributes($this->createMock(OrderAddressExtensionInterface::class));

            return $orderAddress;
        });

        // None of these keys is a declared extension attribute, so the real
        // join processor hands the data back untouched.
        $joinProcessor = $this->createMock(JoinProcessorInterface::class);
        $joinProcessor->method('extractExtensionAttributes')->willReturnArgument(1);

        $this->converter = new ToOrderAddress(
            $repository,
            $this->copy,
            $objectManager->getObject(DataObjectHelper::class, ['joinProcessor' => $joinProcessor])
        );

        $this->quoteAddress = $objectManager->getObject(Address::class);
        $this->quoteAddress->setData([
            'firstname' => 'Ezz',
            'street' => 'تفاصيل الموقف',
            'city' => 'القاهرة',
            'spartrak_pickup_type' => 'depot',
            'spartrak_pickup_id' => null,
            'spartrak_pickup_name' => 'اسم الموقف',
            'spartrak_pickup_address' => 'تفاصيل الموقف',
            'spartrak_pickup_custom' => 1,
            'additional_phone' => '01000000000',
        ]);
        $this->quoteAddress->setExtensionAttributes($this->createMock(AddressExtensionInterface::class));
    }

    public function testCoreConverterAloneDropsTheModuleColumns(): void
    {
        $order = $this->converter->convert($this->quoteAddress, ['address_type' => 'shipping']);

        // The reported defect, reproduced on core's own code: a core field
        // made it, the depot's name did not.
        self::assertSame('Ezz', $order->getData('firstname'));
        self::assertNull($order->getData('spartrak_pickup_name'));
    }

    public function testEveryDeclaredFieldReachesTheOrder(): void
    {
        $plugin = new CarryFieldsetToOrderAddress($this->copy);
        $data = ['address_type' => 'shipping'];

        $order = $plugin->afterConvert(
            $this->converter,
            $this->converter->convert($this->quoteAddress, $data),
            $this->quoteAddress,
            $data
        );

        self::assertSame('اسم الموقف', $order->getData('spartrak_pickup_name'));
        self::assertSame('تفاصيل الموقف', $order->getData('spartrak_pickup_address'));
        self::assertSame('depot', $order->getData('spartrak_pickup_type'));
        self::assertSame(1, $order->getData('spartrak_pickup_custom'));
        self::assertSame('01000000000', $order->getData('additional_phone'));
        self::assertNull($order->getData('spartrak_pickup_id'));
        self::assertSame('shipping', $order->getData('address_type'));
    }

    public function testValuesPassedToTheConverterWin(): void
    {
        $plugin = new CarryFieldsetToOrderAddress($this->copy);
        $data = ['spartrak_pickup_name' => 'explicit'];

        $order = $plugin->afterConvert(
            $this->converter,
            $this->converter->convert($this->quoteAddress, $data),
            $this->quoteAddress,
            $data
        );

        self::assertNotSame('اسم الموقف', $order->getData('spartrak_pickup_name'));
    }
}
