<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Test\Unit\Model\Cart;

use Magento\Checkout\CustomerData\AbstractItem as CustomerDataItem;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item as QuoteItem;
use PHPUnit\Framework\TestCase;
use Spartrak\Rfq\Model\Cart\QuotedLine;
use Spartrak\Rfq\Plugin\Checkout\QuotedMinicartLine;
use Spartrak\Rfq\Plugin\Quote\KeepQuotedQty;

/**
 * The reported case (2026-12-06): a quotation accepted for 100 pistons, then
 * the cart's dropdown changed to another quantity at the same quoted price.
 * The quantity of a quoted line is the quoted one, on every path.
 *
 * Real QuotedLine, plugins and quote items.
 *
 * @covers \Spartrak\Rfq\Model\Cart\QuotedLine
 * @covers \Spartrak\Rfq\Plugin\Quote\KeepQuotedQty
 * @covers \Spartrak\Rfq\Plugin\Checkout\QuotedMinicartLine
 */
class QuotedLineTest extends TestCase
{
    public function testAQuotedLineRefusesAnyOtherQuantity(): void
    {
        $item = $this->item(100.0);

        foreach ([10, 101, '250', 1] as $qty) {
            try {
                $this->plugin()->beforeSetQty($item, $qty);
                self::fail(sprintf('%s was accepted on a line quoted for 100', (string) $qty));
            } catch (LocalizedException $e) {
                self::assertStringContainsString('quoted quantity of 100', $e->getMessage());
                self::assertStringContainsString('Piston 106.5', $e->getMessage());
            }
        }
    }

    public function testTheQuotedQuantityItselfIsAccepted(): void
    {
        // Magento re-sets the current quantity on every totals run
        // (AbstractItem::checkData()), as an int, a float or a string.
        $item = $this->item(100.0);

        foreach ([100, 100.0, '100', '100.0000'] as $qty) {
            $this->plugin()->beforeSetQty($item, $qty);
        }

        $this->expectNotToPerformAssertions();
    }

    public function testAnOrdinaryLineAndALineBeingAddedAreFree(): void
    {
        $this->plugin()->beforeSetQty($this->item(null), 37);
        $this->plugin()->beforeSetQty($this->item(0.0), 37);

        $this->expectNotToPerformAssertions();
    }

    public function testAQuotedLineCannotBeReconfigured(): void
    {
        $quote = $this->createMock(Quote::class);
        $quote->method('getItemById')->with(5)->willReturn($this->item(8.0));

        $this->expectException(LocalizedException::class);
        $this->plugin()->beforeUpdateItem($quote, 5, ['qty' => 8]);
    }

    public function testAnOrdinaryLineCanBeReconfigured(): void
    {
        $quote = $this->createMock(Quote::class);
        $quote->method('getItemById')->willReturn($this->item(null));

        $this->plugin()->beforeUpdateItem($quote, 5, ['qty' => 3]);
        $this->expectNotToPerformAssertions();
    }

    public function testTheMiniCartIsToldWhichLinesAreQuoted(): void
    {
        $plugin = new QuotedMinicartLine(new QuotedLine());
        $subject = $this->createMock(CustomerDataItem::class);

        self::assertSame(
            ['qty' => 100, 'spartrak_rfq_qty' => 100.0],
            $plugin->afterGetItemData($subject, ['qty' => 100], $this->item(100.0))
        );
        self::assertSame(
            ['qty' => 2, 'spartrak_rfq_qty' => null],
            $plugin->afterGetItemData($subject, ['qty' => 2], $this->item(null))
        );
    }

    private function plugin(): KeepQuotedQty
    {
        return new KeepQuotedQty(new QuotedLine());
    }

    private function item(?float $quotedQty): QuoteItem
    {
        /** @var QuoteItem $item */
        $item = (new \ReflectionClass(QuoteItem::class))->newInstanceWithoutConstructor();
        $item->setData([
            'name' => 'Piston 106.5',
            'qty' => $quotedQty ?? 2,
            QuotedLine::QTY_FIELD => $quotedQty,
        ]);

        return $item;
    }
}
