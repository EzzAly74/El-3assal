<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Test\Unit\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\DataObject;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Spartrak\B2bPricing\Model\Config;
use Spartrak\B2bPricing\Model\Price\AudienceGroups;
use Spartrak\B2bPricing\ViewModel\BusinessQuantity;

/**
 * Figma B2B Prices 1605:115537: the business stepper starts at 25; the
 * stock rules still win.
 *
 * @covers \Spartrak\B2bPricing\ViewModel\BusinessQuantity
 */
class BusinessQuantityTest extends TestCase
{
    public function testABusinessShopperStartsAtTheConfiguredQuantity(): void
    {
        self::assertSame(25, $this->viewModel(true)->startingQty($this->product(), 1, 1, 1, 0));
    }

    public function testARetailShopperKeepsTheNativeQuantity(): void
    {
        self::assertSame(1, $this->viewModel(false)->startingQty($this->product(), 1, 1, 1, 0));
    }

    public function testTheIncrementsGridIsRespected(): void
    {
        self::assertSame(30, $this->viewModel(true)->startingQty($this->product(), 6, 6, 6, 0));
    }

    public function testTheMaximumIsRespected(): void
    {
        self::assertSame(20, $this->viewModel(true)->startingQty($this->product(), 1, 1, 1, 20));
    }

    public function testACartEditKeepsTheLineQuantity(): void
    {
        $product = $this->product();
        $product->setData('preconfigured_values', new DataObject(['qty' => 3]));

        self::assertSame(3, $this->viewModel(true)->startingQty($product, 3, 1, 1, 0));
    }

    private function viewModel(bool $business): BusinessQuantity
    {
        $session = $this->createMock(CustomerSession::class);
        $session->method('getCustomerGroupId')->willReturn(11);

        $groups = $this->createMock(AudienceGroups::class);
        $groups->method('forGroup')->willReturn(
            $business ? ['audience' => 'company', 'discount' => 0.0, 'tier_id' => null] : null
        );

        $config = $this->createMock(Config::class);
        $config->method('businessDefaultQty')->willReturn(25);

        $store = $this->createMock(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new BusinessQuantity($session, $groups, $config, $storeManager);
    }

    private function product(): Product
    {
        /** @var Product $product */
        $product = (new \ReflectionClass(Product::class))->newInstanceWithoutConstructor();

        return $product;
    }
}
