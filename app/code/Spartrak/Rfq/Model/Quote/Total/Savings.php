<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\Quote\Total;

use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Quote\Api\Data\CartItemInterface;
use Magento\Quote\Api\Data\ShippingAssignmentInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address\Total;
use Magento\Quote\Model\Quote\Address\Total\AbstractTotal;
use Magento\Quote\Model\Quote\Item\AbstractItem;
use Spartrak\Rfq\Model\ResourceModel\Request as RequestResource;

/**
 * «خصم عرض السعر Q-1045» in the cart and checkout summary (Figma C1 / C2).
 *
 *   C1   المجموع الفرعي (5 منتجات)   24,180.00   the lines at their struck prices
 *        خصم عرض السعر Q-1045        -2,228.00   Σ (struck − quoted) × qty
 *        المجموع الكلي               21,952.00
 *
 *   C2   piston 8 → 10, pump removed, a «ديسك دبرياج» of their own added:
 *        19,130.00 / -1,570.00 / 17,560.00
 *
 * The quoted lines carry the quotation's net price as their custom price
 * (Model\Cart\QuoteToCart), so Magento's own subtotal and grand total are
 * already right. This total is DISPLAY ONLY, like Spartrak_B2bPricing's
 * «وفرت»: it adds nothing to the grand total, and Spartrak_Checkout's subtotal
 * row adds back every `*_savings` segment so the summary reads as Figma
 * writes it.
 *
 * "Struck" is the item's base original price — what the cart line prints
 * struck through — so the row always equals what the lines show. It is live:
 * a changed quantity keeps the per-unit discount, a removed line takes its
 * discount with it, and a product the customer added has no quotation link.
 */
class Savings extends AbstractTotal
{
    public const CODE = 'spartrak_rfq_savings';

    public function __construct(
        private readonly RequestResource $requestResource,
        private readonly PriceCurrencyInterface $priceCurrency
    ) {
        $this->setCode(self::CODE);
    }

    /**
     * @inheritDoc
     */
    public function collect(Quote $quote, ShippingAssignmentInterface $shippingAssignment, Total $total)
    {
        parent::collect($quote, $shippingAssignment, $total);

        $total->setData(self::CODE, 0.0);
        $total->setData('base_' . self::CODE, 0.0);
        $total->setData(self::CODE . '_requests', []);

        $items = $shippingAssignment->getItems();

        if (!$items) {
            return $this;
        }

        $base = 0.0;
        $requestIds = [];

        foreach ($items as $item) {
            $requestId = $this->requestId($item);

            if ($requestId === null) {
                continue;
            }

            $requestIds[$requestId] = $requestId;
            $base += $this->baseSaving($item);
        }

        $base = $this->priceCurrency->round($base);

        $total->setData('base_' . self::CODE, $base);
        $total->setData(self::CODE, $this->priceCurrency->convertAndRound($base, $quote->getStore()));
        $total->setData(self::CODE . '_requests', array_values($requestIds));

        return $this;
    }

    /**
     * @inheritDoc
     * @return array<string, mixed>
     */
    public function fetch(Quote $quote, Total $total)
    {
        $amount = (float) $total->getData(self::CODE);

        if ($amount <= 0.0) {
            return [];
        }

        /** @var int[] $requestIds */
        $requestIds = (array) $total->getData(self::CODE . '_requests');
        $numbers = implode('، ', $this->requestResource->incrementIds($requestIds));

        return [
            'code' => self::CODE,
            'title' => $numbers !== '' ? __('Quotation discount %1', $numbers) : __('Quotation discount'),
            'value' => -$amount,
        ];
    }

    private function requestId(CartItemInterface $item): ?int
    {
        if (!$item instanceof AbstractItem || $item->getParentItem()) {
            return null;
        }

        $requestId = (int) $item->getData('spartrak_rfq_request_id');

        return $requestId > 0 && (int) $item->getData('spartrak_rfq_item_id') > 0 ? $requestId : null;
    }

    /**
     * One quoted line's saving, in the base currency. Never negative: a line
     * quoted above its catalogue price is not a discount.
     */
    private function baseSaving(CartItemInterface $item): float
    {
        if (!$item instanceof AbstractItem) {
            return 0.0;
        }

        $saving = (float) $item->getBaseOriginalPrice() * (float) $item->getTotalQty()
            - (float) $item->getBaseRowTotal();

        return $saving > 0.0 ? $saving : 0.0;
    }
}
