<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Quote\Total;

use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Quote\Api\Data\CartItemInterface;
use Magento\Quote\Api\Data\ShippingAssignmentInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address\Total;
use Magento\Quote\Model\Quote\Address\Total\AbstractTotal;
use Magento\Quote\Model\Quote\Item\AbstractItem;
use Spartrak\B2bPricing\Model\Price\AudienceGroups;
use Spartrak\B2bPricing\Model\Price\PricedProductTypes;

/**
 * "وفرت": what a business cart saves against the prices its lines strike.
 *
 * Figma 1606:125752 (desktop) / 1616:140218 (mobile), company in a tier:
 *
 *   المجموع الفرعي   2,295.00   the lines at their BUSINESS prices
 *   وفرت            -229.50    Σ (struck − paid) × qty
 *   المجموع الكلي   2,065.50
 *
 * The lines carry the tier price (Model\Price\Projector), so Magento's own
 * subtotal is already 2,065.50 and the grand total is right. This total is
 * DISPLAY ONLY: it never adds to the grand total, nothing is charged or
 * refunded by it, and it is not copied to the order. It states how much of
 * the subtotal came off; Spartrak_Checkout's subtotal row adds back every
 * segment whose code ends in `_savings`, so the summary reads the way Figma
 * writes it.
 *
 * "Struck" is the item's base original price, which the subtotal collector
 * takes from $product->getPrice() — the business price under a tier — and
 * which the cart line already prints struck through. So the row always
 * equals the sum of what the lines show.
 *
 * Business shoppers only. A retail cart's savings row is the cart-rule
 * discount (Magento_SalesRule), and this must not add a second one beside it.
 * A line with a CUSTOM price (a quotation's price, Spartrak_Rfq, or an admin
 * edit) is not a tier saving and is left to whoever set that price.
 */
class Savings extends AbstractTotal
{
    public const CODE = 'spartrak_b2b_savings';

    public function __construct(
        private readonly AudienceGroups $audienceGroups,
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

        $items = $shippingAssignment->getItems();

        if (!$items || $this->audienceGroups->forGroup((int) $quote->getCustomerGroupId()) === null) {
            return $this;
        }

        $base = 0.0;

        foreach ($items as $item) {
            $base += $this->baseSaving($item);
        }

        $base = $this->priceCurrency->round($base);

        $total->setData('base_' . self::CODE, $base);
        $total->setData(self::CODE, $this->priceCurrency->convertAndRound($base, $quote->getStore()));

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

        return [
            'code' => self::CODE,
            'title' => __('You saved'),
            'value' => -$amount,
        ];
    }

    /**
     * One line's saving, in the base currency.
     *
     * Only the lines that own a price: a configurable's or bundle's child is
     * priced through its parent, and the B2B prices apply to simple, virtual
     * and downloadable products alone (Model\Price\PricedProductTypes).
     */
    private function baseSaving(CartItemInterface $item): float
    {
        if (!$item instanceof AbstractItem || $item->getParentItem() || $item->getCustomPrice() !== null) {
            return 0.0;
        }

        $product = $item->getProduct();

        if (!PricedProductTypes::includes($product !== null ? (string) $product->getTypeId() : null)) {
            return 0.0;
        }

        $saving = (float) $item->getBaseOriginalPrice() * (float) $item->getTotalQty()
            - (float) $item->getBaseRowTotal();

        return $saving > 0.0 ? $saving : 0.0;
    }
}
