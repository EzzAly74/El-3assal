<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Test\Unit\Model\Quote\Total;

use Magento\Catalog\Model\Product;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Quote\Api\Data\ShippingAssignmentInterface;
use Magento\Quote\Api\Data\ShippingInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\Total;
use Magento\Quote\Model\Quote\Item;
use Magento\Store\Model\Store;
use PHPUnit\Framework\TestCase;
use Spartrak\B2bPricing\Model\Price\AudienceGroups;
use Spartrak\B2bPricing\Model\Quote\Total\Savings;

/**
 * Figma 1606:125752, company in a 10% tier: three lines at 765 / 720 / 810,
 * charged 688.50 / 648 / 729 — "وفرت -229.50", grand total untouched.
 *
 * @covers \Spartrak\B2bPricing\Model\Quote\Total\Savings
 */
class SavingsTest extends TestCase
{
    private const COMPANY_GOLD = 11;
    private const RETAIL = 1;

    public function testTheFigmaTierCartSaves229Point50(): void
    {
        $total = $this->collect(self::COMPANY_GOLD, [
            $this->item(765.0, 688.5, 1),
            $this->item(720.0, 648.0, 1),
            $this->item(810.0, 729.0, 1),
        ]);

        self::assertSame(229.5, $total->getData(Savings::CODE));
        self::assertSame(
            ['code' => Savings::CODE, 'title' => 'You saved', 'value' => -229.5],
            $this->fetch($total)
        );
    }

    public function testQuantityMultipliesTheSaving(): void
    {
        $total = $this->collect(self::COMPANY_GOLD, [$this->item(810.0, 729.0 * 25, 25)]);

        self::assertSame(2025.0, $total->getData(Savings::CODE));
    }

    public function testAnUntieredBusinessCartHasNoRow(): void
    {
        $total = $this->collect(self::COMPANY_GOLD, [$this->item(810.0, 810.0, 1)]);

        self::assertSame([], $this->fetch($total));
    }

    /**
     * A retail cart's savings row is the cart-rule discount; this total must
     * not add a second one.
     */
    public function testARetailCartIsNotCounted(): void
    {
        $total = $this->collect(self::RETAIL, [$this->item(896.25, 849.99, 1)]);

        self::assertSame([], $this->fetch($total));
    }

    public function testChildLinesAndCompositeTypesAreSkipped(): void
    {
        $child = $this->item(810.0, 729.0, 1);
        $child->setParentItem($this->item(900.0, 900.0, 1));

        $total = $this->collect(self::COMPANY_GOLD, [
            $child,
            $this->item(810.0, 729.0, 1, 'configurable'),
        ]);

        self::assertSame(0.0, (float) $total->getData(Savings::CODE));
    }

    /**
     * @param Item[] $items
     */
    private function collect(int $groupId, array $items): Total
    {
        $quote = $this->createMock(Quote::class);
        $quote->method('getCustomerGroupId')->willReturn($groupId);
        $quote->method('getStore')->willReturn($this->createMock(Store::class));

        $shipping = $this->createMock(ShippingInterface::class);
        $shipping->method('getAddress')->willReturn($this->createMock(Address::class));

        $assignment = $this->createMock(ShippingAssignmentInterface::class);
        $assignment->method('getShipping')->willReturn($shipping);
        $assignment->method('getItems')->willReturn($items);

        $total = new Total([], $this->createMock(Json::class));
        $this->savings()->collect($quote, $assignment, $total);

        return $total;
    }

    /**
     * @return array<string, mixed>
     */
    private function fetch(Total $total): array
    {
        $result = $this->savings()->fetch($this->createMock(Quote::class), $total);

        if (isset($result['title'])) {
            $result['title'] = (string) $result['title'];
        }

        return $result;
    }

    private function savings(): Savings
    {
        $groups = $this->createMock(AudienceGroups::class);
        $groups->method('forGroup')->willReturnCallback(
            static fn (int $id): ?array => $id === self::COMPANY_GOLD
                ? ['audience' => 'company', 'discount' => 10.0, 'tier_id' => 7]
                : null
        );

        $currency = $this->createMock(PriceCurrencyInterface::class);
        $currency->method('round')->willReturnCallback(static fn ($v) => round((float) $v, 2));
        $currency->method('convertAndRound')->willReturnCallback(static fn ($v) => round((float) $v, 2));

        return new Savings($groups, $currency);
    }

    /**
     * The REAL quote item: getTotalQty() and getParentItem() are its own.
     */
    private function item(float $baseOriginalPrice, float $baseRowTotal, float $qty, string $type = 'simple'): Item
    {
        /** @var Item $item */
        $item = (new \ReflectionClass(Item::class))->newInstanceWithoutConstructor();
        // Item::getProductType() asks the product, as it does in a real cart.
        /** @var Product $product */
        $product = (new \ReflectionClass(Product::class))->newInstanceWithoutConstructor();
        $product->setData('type_id', $type);

        $item->setData([
            'product' => $product,
            'base_original_price' => $baseOriginalPrice,
            'base_row_total' => $baseRowTotal,
            'qty' => $qty,
        ]);

        return $item;
    }
}
