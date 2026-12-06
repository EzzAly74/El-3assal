<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Price;

use Magento\Catalog\Model\Product;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Spartrak\B2bPricing\Model\Tier\Exclusions;

/**
 * Puts a customer group's own prices onto loaded products, so every
 * price-rendering surface downstream is unmodified Magento.
 *
 * WHAT IT WRITES (Figma, B2B Prices frames)
 * =========================================
 *
 *   price          ← the REFERENCE: the business price when the product has
 *                    one for this audience, otherwise the list price
 *   special_price  ← what this shopper pays, when it is lower than that
 *
 * So an approved company with no tier sees one price, its business price —
 * no struck list price, no badge (1605:115537). A company in a tier sees the
 * business price struck and the tier price beside it, and the image badge
 * reads the tier percentage (1606:124871). Both fall out of Magento's own
 * RegularPrice / SpecialPrice / FinalPrice, the cart's original price and the
 * theme's badge arithmetic, with nothing overridden:
 *
 *   RegularPrice::getValue()        reads $product->getPrice()
 *   SpecialPrice::getSpecialPrice() reads $product->getSpecialPrice()
 *   Quote\Address\Total\Subtotal    original price = $product->getPrice()
 *
 * The earlier projection left `price` as the list price and put the business
 * price in `special_price`, which drew the list price struck through for every
 * business account — the opposite of the design.
 *
 * WHY A SERVICE AND TWO CALLERS
 * =============================
 * Products reach a price two ways. On a storefront page they are loaded by a
 * product or collection load, under the shopper's session group
 * (Observer\ProjectB2bPrices, frontend only). In the cart they are attached
 * to quote items, and the cart is re-totalled through REST
 * (`carts/mine/totals-information`, the shipping estimator, the checkout),
 * where no frontend observer runs — so a business cart re-totalled there was
 * priced at retail. Observer\ProjectQuoteItemPrice projects at
 * `sales_quote_item_set_product` with the QUOTE's customer group, in every
 * area, the same way Magento_CatalogRule prices a quote item by
 * $product->getCustomerGroupId() rather than by the session.
 *
 * RE-PROJECTING IS SAFE
 * =====================
 * The first projection keeps the catalogue values under SOURCE_KEY and every
 * later one starts from them, never from its own output. Without that, a
 * product projected twice (collection load, then the quote item) would
 * discount an already-discounted special a second time, and a product handed
 * to a retail quote after a business render would keep business prices. A
 * product that was reloaded since (its `price` no longer the one written
 * here) is read afresh.
 *
 * COST FOR A RETAIL SHOPPER
 * =========================
 * One cached array lookup, then a hasData() per product to undo a projection
 * that, for a retail shopper, never happened. No query.
 */
class Projector
{
    /** Where the catalogue's own values are kept while a product is projected. */
    public const SOURCE_KEY = 'spartrak_b2b_price_source';

    private const SOURCE_FIELDS = ['price', 'special_price', 'special_from_date', 'special_to_date'];

    public function __construct(
        private readonly AudienceGroups $audienceGroups,
        private readonly Calculator $calculator,
        private readonly Exclusions $exclusions,
        private readonly TimezoneInterface $localeDate
    ) {
    }

    /**
     * @param iterable<mixed> $products
     */
    public function projectAll(iterable $products, int $customerGroupId): void
    {
        $audience = $this->audienceGroups->forGroup($customerGroupId);

        if ($audience === null) {
            foreach ($products as $product) {
                if ($product instanceof Product && $product->hasData(self::SOURCE_KEY)) {
                    $this->restore($product);
                }
            }

            return;
        }

        $pending = [];

        foreach ($products as $product) {
            if (!$product instanceof Product || !PricedProductTypes::includes($product->getTypeId())) {
                continue;
            }

            if ($this->isProjectedFor($product, $customerGroupId)) {
                continue;
            }

            $pending[] = $product;
        }

        if ($pending === []) {
            return;
        }

        $excluded = $this->excludedIds($audience, $pending);

        foreach ($pending as $product) {
            $this->project(
                $product,
                $audience['audience'],
                isset($excluded[(int) $product->getId()]) ? 0.0 : $audience['discount'],
                $customerGroupId
            );
        }
    }

    private function project(Product $product, string $accountType, float $discountPercent, int $groupId): void
    {
        $source = $this->source($product);
        $original = $this->floatOrNull($source['price']);

        if ($original === null || $original <= 0.0) {
            // No usable list price. Inventing 0 would make the product free,
            // so it is left exactly as the catalogue has it.
            $this->restore($product);

            return;
        }

        $audiencePrice = $this->floatOrNull($product->getData(Audience::priceAttribute($accountType)));

        // AN AUDIENCE PRICE REPLACES THE RETAIL OFFER rather than competing
        // with it: a negotiated price must not be moved by a promotion aimed
        // at the public. With none, the shopper buys on retail terms.
        $special = $audiencePrice ?? $this->activeRetailSpecial($source);

        $reference = $this->calculator->reference($original, $audiencePrice);
        $final = $this->calculator->finalPrice($original, $special, $discountPercent);

        $product->setData('price', $reference);
        // The window has been evaluated already, in this store's timezone.
        // Clearing the dates tells Magento's SpecialPrice that the figure is
        // in force; the retail special's dates no longer describe it.
        $product->setData('special_price', $final < $reference ? $final : null);
        $product->setData('special_from_date', null);
        $product->setData('special_to_date', null);

        $product->setData(self::SOURCE_KEY, $source + ['group_id' => $groupId, 'projected' => $reference]);
    }

    /**
     * The catalogue values: the ones kept by an earlier projection, unless the
     * product has been reloaded since.
     *
     * @return array<string, mixed>
     */
    private function source(Product $product): array
    {
        $kept = $product->getData(self::SOURCE_KEY);

        if (is_array($kept) && $this->stillProjected($product, $kept)) {
            return array_intersect_key($kept, array_flip(self::SOURCE_FIELDS));
        }

        $source = [];
        foreach (self::SOURCE_FIELDS as $field) {
            $source[$field] = $product->getData($field);
        }

        return $source;
    }

    private function restore(Product $product): void
    {
        $kept = $product->getData(self::SOURCE_KEY);
        $product->unsetData(self::SOURCE_KEY);

        if (!is_array($kept) || !$this->stillProjected($product, $kept)) {
            return;
        }

        foreach (self::SOURCE_FIELDS as $field) {
            $product->setData($field, $kept[$field] ?? null);
        }
    }

    private function isProjectedFor(Product $product, int $groupId): bool
    {
        $kept = $product->getData(self::SOURCE_KEY);

        return is_array($kept)
            && (int) ($kept['group_id'] ?? -1) === $groupId
            && $this->stillProjected($product, $kept);
    }

    /**
     * @param array<string, mixed> $kept
     */
    private function stillProjected(Product $product, array $kept): bool
    {
        $projected = $this->floatOrNull($kept['projected'] ?? null);
        $current = $this->floatOrNull($product->getData('price'));

        return $projected !== null && $current !== null && abs($projected - $current) < 0.00001;
    }

    /**
     * Which of these products the tier does not discount: one query for the
     * whole set, and none at all without a tier discount.
     *
     * @param array{audience: string, discount: float, tier_id: int|null} $audience
     * @param Product[] $products
     * @return array<int, int> excluded product id => position, for isset()
     */
    private function excludedIds(array $audience, array $products): array
    {
        $tierId = $audience['tier_id'] ?? null;

        if ($tierId === null || $audience['discount'] <= 0.0) {
            return [];
        }

        $productIds = array_values(array_filter(array_map(
            static fn (Product $product): int => (int) $product->getId(),
            $products
        )));

        return array_flip($this->exclusions->excludedAmong($tierId, $productIds));
    }

    /**
     * The retail special, only while its window is open.
     *
     * @param array<string, mixed> $source
     */
    private function activeRetailSpecial(array $source): ?float
    {
        $special = $this->floatOrNull($source['special_price'] ?? null);

        if ($special === null) {
            return null;
        }

        $inWindow = $this->localeDate->isScopeDateInInterval(
            null,
            $source['special_from_date'] ?? null,
            $source['special_to_date'] ?? null
        );

        return $inWindow ? $special : null;
    }

    private function floatOrNull(mixed $value): ?float
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }
}
