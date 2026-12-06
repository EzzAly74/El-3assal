<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Test\Unit\Model\Quote\Total;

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
use Spartrak\Rfq\Model\Quote\Total\Savings;
use Spartrak\Rfq\Model\ResourceModel\Request as RequestResource;

/**
 * Figma C1 / C2 on REAL quote items (getTotalQty and getParentItem are the
 * item's own):
 *
 *   C1  four discounted quoted lines + the undiscounted oil filter
 *       24,180.00 − 2,228.00 → «خصم عرض السعر Q-1045» 2,228.00
 *   C2  piston 8 → 10 (still 729.00), pump removed, own «ديسك دبرياج» added
 *       → 1,570.00
 *
 * @covers \Spartrak\Rfq\Model\Quote\Total\Savings
 */
class SavingsTest extends TestCase
{
    private const REQUEST = 45;

    public function testTheFigmaC1CartSaves2228(): void
    {
        $total = $this->collect([
            $this->quoted(810.0, 729.0, 8),
            $this->quoted(500.0, 450.0, 8),
            $this->quoted(2050.0, 1845.0, 4),
            $this->quoted(95.0, 95.0, 20),
            $this->quoted(1200.0, 1080.0, 3),
        ]);

        self::assertSame(2228.0, $total->getData(Savings::CODE));
        self::assertSame(
            ['code' => Savings::CODE, 'title' => 'Quotation discount Q-1045', 'value' => -2228.0],
            $this->fetch($total)
        );
    }

    public function testTheFigmaC2EditedCartSaves1570(): void
    {
        $total = $this->collect([
            $this->quoted(810.0, 729.0, 10),
            $this->quoted(500.0, 450.0, 8),
            $this->quoted(95.0, 95.0, 20),
            $this->quoted(1200.0, 1080.0, 3),
            $this->item(765.0, 765.0, 2),
        ]);

        self::assertSame(1570.0, $total->getData(Savings::CODE));
    }

    public function testACartWithoutQuotedLinesHasNoRow(): void
    {
        $total = $this->collect([$this->item(810.0, 729.0, 1)]);

        self::assertSame(0.0, (float) $total->getData(Savings::CODE));
        self::assertSame([], $this->fetch($total));
    }

    public function testALineQuotedAboveItsCataloguePriceIsNotASaving(): void
    {
        $total = $this->collect([$this->quoted(100.0, 120.0, 1)]);

        self::assertSame([], $this->fetch($total));
    }

    public function testAChildLineIsSkipped(): void
    {
        $child = $this->quoted(810.0, 729.0, 1);
        $child->setParentItem($this->item(900.0, 900.0, 1));

        $total = $this->collect([$child]);

        self::assertSame(0.0, (float) $total->getData(Savings::CODE));
    }

    /**
     * @param Item[] $items
     */
    private function collect(array $items): Total
    {
        $quote = $this->createMock(Quote::class);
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
        $requests = $this->createMock(RequestResource::class);
        $requests->method('incrementIds')->willReturnCallback(
            static fn (array $ids): array => $ids === [self::REQUEST] ? ['Q-1045'] : []
        );

        $currency = $this->createMock(PriceCurrencyInterface::class);
        $currency->method('round')->willReturnCallback(static fn ($v) => round((float) $v, 2));
        $currency->method('convertAndRound')->willReturnCallback(static fn ($v) => round((float) $v, 2));

        return new Savings($requests, $currency);
    }

    /**
     * A line added by accepting the quotation: its custom price is the net
     * price, so the row total is net × qty.
     */
    private function quoted(float $original, float $net, float $qty): Item
    {
        $item = $this->item($original, round($net * $qty, 2), $qty);
        $item->setData('spartrak_rfq_request_id', self::REQUEST);
        $item->setData('spartrak_rfq_item_id', 100 + (int) $original);

        return $item;
    }

    private function item(float $baseOriginalPrice, float $baseRowTotal, float $qty): Item
    {
        /** @var Item $item */
        $item = (new \ReflectionClass(Item::class))->newInstanceWithoutConstructor();
        /** @var Product $product */
        $product = (new \ReflectionClass(Product::class))->newInstanceWithoutConstructor();
        $product->setData('type_id', 'simple');

        $item->setData([
            'product' => $product,
            'base_original_price' => $baseOriginalPrice,
            'base_row_total' => $baseRowTotal,
            'qty' => $qty,
        ]);

        return $item;
    }
}
