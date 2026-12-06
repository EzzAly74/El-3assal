<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\Cart;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Psr\Log\LoggerInterface;
use Spartrak\Rfq\Model\Item;
use Spartrak\Rfq\Model\Request;

/**
 * Accepting a quotation puts its lines in the cart (Figma C1).
 *
 * WHY A CUSTOM PRICE, AND WHAT FOLLOWS FROM IT
 * ============================================
 * Each available line is added at its quoted quantity with the quoted NET
 * price as the line's custom price, and remembers its quotation line
 * (quote_item.spartrak_rfq_item_id) and its quoted quantity
 * (quote_item.spartrak_rfq_qty). Then:
 *
 *   quantity changed                              refused: the quoted price is
 *                                                 for the quoted quantity
 *                                                 (Model\Cart\QuotedLine —
 *                                                 client decision 2026-12-06,
 *                                                 replacing Figma C2's 8 → 10)
 *   line removed                                  its discount goes with it
 *   a product the customer adds                   no custom price, no discount
 *   the negotiation coupon (5%)                   a cart rule on the net
 *                                                 prices: 5% × 21,952 =
 *                                                 1,097.60, as D4·a computes
 *
 * The order records the net price the customer actually agreed to pay. The
 * «خصم عرض السعر» summary row is display-only
 * (Model\Quote\Total\Savings), like the business tier's «وفرت».
 *
 * Lines «مش متوفرة», and lines the sales team did not match to a catalogue
 * product, are not added: there is nothing to sell.
 */
class QuoteToCart
{
    public const OPTION_CODE = 'spartrak_rfq_item_id';

    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Every line that should go to the cart either goes, or comes back with
     * the reason it did not (Magento's own stock / salability message, or
     * "not linked to a catalogue product"). Nothing is swallowed: the
     * customer is told which parts stayed out and why, and each refusal is
     * logged for the sales team.
     *
     * Lines the sales team marked «مش متوفرة» are not candidates at all and
     * are not reported.
     *
     * @param Item[] $items
     * @return array{added: int, skipped: string[]} skipped: "part — reason"
     * @throws LocalizedException when none could be added, with every reason
     */
    public function add(Request $request, array $items, Quote $quote): array
    {
        $added = 0;
        $skipped = [];
        $storeId = (int) $quote->getStoreId();

        foreach ($items as $item) {
            if (!$item->isAvailable() || $item->getQty() <= 0 || $item->getData('unit_price') === null) {
                continue;
            }

            $reason = $this->addLine($request, $item, $quote, $storeId);

            if ($reason === null) {
                $added++;
                continue;
            }

            $skipped[] = (string) __('%1 — %2', $this->label($item), $reason);
            $this->logger->warning(sprintf(
                'Spartrak_Rfq: line %d (%s) of %s was not added to the cart: %s',
                (int) $item->getId(),
                $this->label($item),
                (string) $request->getIncrementId(),
                $reason
            ));
        }

        if ($added === 0) {
            throw new LocalizedException(__(
                'None of the quoted parts could be added to your cart: %1. Please contact us.',
                $skipped !== [] ? implode('; ', $skipped) : (string) __('no available parts')
            ));
        }

        if ($request->isCouponApplied()) {
            $quote->setCouponCode((string) $request->getCouponCode());
        }

        $quote->setTotalsCollectedFlag(false);
        $quote->collectTotals();

        return ['added' => $added, 'skipped' => $skipped];
    }

    /**
     * @return string|null null when the line is in the cart, otherwise why not
     */
    private function addLine(Request $request, Item $item, Quote $quote, int $storeId): ?string
    {
        $productId = $item->getProductId();

        if ($productId === null) {
            return (string) __('not linked to a product in our catalogue');
        }

        try {
            $product = $this->productRepository->getById($productId, false, $storeId, true);
            // An option of its own keeps the quoted line apart: the same
            // product already in the cart (or added later) is never merged
            // into it, so the quoted price never spreads to units the
            // customer added themselves (C2: own products, no discount).
            $product->addCustomOption(self::OPTION_CODE, (string) (int) $item->getId());
            $quoteItem = $quote->addProduct($product, new DataObject(['qty' => $item->getQty()]));
        } catch (LocalizedException $e) {
            return $e->getMessage();
        } catch (\Exception $e) {
            $this->logger->error($e);

            return (string) __('it could not be added');
        }

        if (!$quoteItem instanceof Quote\Item) {
            // addProduct() reports a refusal (stock, options) as a string.
            return (string) $quoteItem;
        }

        $price = $item->getUnitPrice();
        $quoteItem->setCustomPrice($price);
        $quoteItem->setOriginalCustomPrice($price);
        $quoteItem->getProduct()->setIsSuperMode(true);
        $quoteItem->setData('spartrak_rfq_item_id', (int) $item->getId());
        $quoteItem->setData('spartrak_rfq_request_id', (int) $request->getId());
        // From here on the line's quantity is the quoted one
        // (Model\Cart\QuotedLine). Set last: until now addProduct() was
        // still giving the new line its quantity.
        $quoteItem->setData(QuotedLine::QTY_FIELD, (float) $item->getQty());

        return null;
    }

    /**
     * How the customer knows the line: its part number, else SKU, else the
     * description (the B3 table's first columns).
     */
    private function label(Item $item): string
    {
        foreach (['part_number', 'sku', 'name'] as $key) {
            $value = trim((string) $item->getData($key));

            if ($value !== '') {
                return $value;
            }
        }

        return '#' . (int) $item->getId();
    }
}
