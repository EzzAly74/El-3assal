<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Test\Unit\Model\Cart;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item as QuoteItem;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Spartrak\Rfq\Model\Cart\QuoteToCart;
use Spartrak\Rfq\Model\Item;
use Spartrak\Rfq\Model\Request;

/**
 * «قبول عرض السعر»: a part that cannot go to the cart must say why. The bug
 * this guards: every refusal (stock, salability, an unmatched SKU) was
 * swallowed, and the customer only read «مقدرناش نضيف أي قطعة … كلمنا».
 *
 * Real quotation Item / Request and real quote items; the cart's
 * addProduct() is stubbed to answer as Magento does (an item, a refusal
 * string, or an exception).
 *
 * @covers \Spartrak\Rfq\Model\Cart\QuoteToCart
 */
class QuoteToCartTest extends TestCase
{
    private const IN_STOCK = 10;
    private const OUT_OF_STOCK = 20;
    private const REFUSED = 30;

    public function testAddedLinesCarryTheQuotedNetPriceAndLink(): void
    {
        $quoteItem = $this->quoteItem();
        $result = (new QuoteToCart($this->products(), $this->createMock(LoggerInterface::class)))
            ->add($this->request(), [$this->line(1, self::IN_STOCK, 729.0)], $this->cart($quoteItem));

        self::assertSame(['added' => 1, 'skipped' => []], $result);
        self::assertSame(729.0, $quoteItem->getCustomPrice());
        self::assertSame(1, $quoteItem->getData('spartrak_rfq_item_id'));
        self::assertSame(45, $quoteItem->getData('spartrak_rfq_request_id'));
        self::assertSame(8.0, $quoteItem->getData('spartrak_rfq_qty'), 'held to the quoted quantity');
    }

    public function testWhenNothingFitsTheCustomerReadsEveryReason(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(3))->method('warning');

        try {
            (new QuoteToCart($this->products(), $logger))->add($this->request(), [
                $this->line(1, self::OUT_OF_STOCK, 729.0, '3135J063'),
                $this->line(2, self::REFUSED, 450.0, '4181A010'),
                $this->line(3, null, 95.0, '2654407'),
                $this->line(4, self::IN_STOCK, null, '1883486M91'), // «مش متوفرة»: not a candidate
            ], $this->cart($this->quoteItem()));
            self::fail('Expected the accept to be refused.');
        } catch (LocalizedException $e) {
            self::assertSame(
                'None of the quoted parts could be added to your cart: '
                . '3135J063 — The requested qty is not available; '
                . '4181A010 — This product is out of stock.; '
                . '2654407 — not linked to a product in our catalogue. Please contact us.',
                $e->getMessage()
            );
        }
    }

    public function testSomePartsInSomeOutReportsTheOnesLeftOut(): void
    {
        $result = (new QuoteToCart($this->products(), $this->createMock(LoggerInterface::class)))
            ->add($this->request(), [
                $this->line(1, self::IN_STOCK, 729.0, '3135J063'),
                $this->line(2, self::OUT_OF_STOCK, 450.0, '4181A010'),
            ], $this->cart($this->quoteItem()));

        self::assertSame(1, $result['added']);
        self::assertSame(['4181A010 — The requested qty is not available'], $result['skipped']);
    }

    private function products(): ProductRepositoryInterface
    {
        $repository = $this->createMock(ProductRepositoryInterface::class);
        $repository->method('getById')->willReturnCallback(function (int $id): Product {
            $product = $this->createMock(Product::class);
            $product->method('getId')->willReturn($id);

            return $product;
        });

        return $repository;
    }

    private function cart(QuoteItem $added): Quote
    {
        $cart = $this->createMock(Quote::class);
        $cart->method('getStoreId')->willReturn(1);
        $cart->method('addProduct')->willReturnCallback(
            static function (Product $product) use ($added) {
                return match ((int) $product->getId()) {
                    self::OUT_OF_STOCK => throw new LocalizedException(__('The requested qty is not available')),
                    self::REFUSED => 'This product is out of stock.',
                    default => $added,
                };
            }
        );

        return $cart;
    }

    private function quoteItem(): QuoteItem
    {
        /** @var QuoteItem $item */
        $item = (new \ReflectionClass(QuoteItem::class))->newInstanceWithoutConstructor();
        $item->setData('product', $this->createMock(Product::class));

        return $item;
    }

    private function request(): Request
    {
        /** @var Request $request */
        $request = (new \ReflectionClass(Request::class))->newInstanceWithoutConstructor();
        $request->setData(['entity_id' => 45, 'increment_id' => 'Q-1045']);
        $request->setIdFieldName('entity_id');

        return $request;
    }

    private function line(int $id, ?int $productId, ?float $unitPrice, string $partNumber = ''): Item
    {
        /** @var Item $line */
        $line = (new \ReflectionClass(Item::class))->newInstanceWithoutConstructor();
        $line->setIdFieldName('item_id');
        $line->setData([
            'item_id' => $id,
            'product_id' => $productId,
            'part_number' => $partNumber,
            'qty' => 8,
            'unit_price' => $unitPrice,
            'is_available' => $unitPrice === null ? 0 : 1,
        ]);

        return $line;
    }
}
