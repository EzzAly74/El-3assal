<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Price;

use Magento\Catalog\Model\Product;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Spartrak\B2bPricing\Model\ResourceModel\AudiencePrice;
use Spartrak\B2bPricing\Model\Tier\Exclusions;

/**
 * Puts a customer group's own prices onto loaded products, so every
 * price-rendering surface downstream is unmodified Magento.
 *
 * WHAT IT WRITES
 * ==============
 *
 *   price          ← left as the ONE list price, the same for every shopper
 *   special_price  ← what this shopper pays, when it is lower than that
 *
 * Client rule (2026-12-06): every audience sees the list price struck
 * («قبل الخصم») and its own price beside it («بعد الخصم»). A distributor on a
 * 500 list price with a 350 distributor price sees 500 struck and 350; in a
 * 10% tier, 500 struck and 315. That falls out of Magento's own RegularPrice /
 * SpecialPrice / FinalPrice, the cart's original price and the theme's badge
 * arithmetic, with nothing overridden:
 *
 *   RegularPrice::getValue()        reads $product->getPrice()
 *   SpecialPrice::getSpecialPrice() reads $product->getSpecialPrice()
 *   Quote\Address\Total\Subtotal    original price = $product->getPrice()
 *
 * (An earlier reading of the Figma B2B frames wrote the business price into
 * `price`, so an untiered business account saw its price alone with nothing
 * struck. The client has withdrawn that: there is one original price.)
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
        private readonly TimezoneInterface $localeDate,
        private readonly AudiencePrice $audiencePrices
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

        $this->loadMissingAudiencePrices($pending, $audience['audience']);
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
        $figures = $this->figures($product, $source, $accountType, $discountPercent);

        if ($figures === null) {
            // No usable list price. Inventing 0 would make the product free,
            // so it is left exactly as the catalogue has it.
            $this->restore($product);

            return;
        }

        ['original' => $original, 'final' => $final] = $figures;

        $product->setData('price', $original);
        // The window has been evaluated already, in this store's timezone.
        // Clearing the dates tells Magento's SpecialPrice that the figure is
        // in force; the retail special's dates no longer describe it.
        $product->setData('special_price', $final < $original ? $final : null);
        $product->setData('special_from_date', null);
        $product->setData('special_to_date', null);

        $product->setData(self::SOURCE_KEY, $source + ['group_id' => $groupId, 'projected' => $original]);
    }

    /**
     * The list price and what this customer group pays, per product, WITHOUT
     * touching the products — for callers outside the storefront that need
     * the figures rather than a priced object (Spartrak_Rfq's sheet import
     * prices a quotation for the requesting account with exactly the rule the
     * cart will apply when the quotation is accepted).
     *
     * A retail group gets the retail figures: the list price, and the retail
     * special while its window is open. Products without a usable list price
     * are left out rather than priced at zero.
     *
     * @param iterable<mixed> $products loaded with price, special_price,
     *        special_from_date, special_to_date and both b2b_*_price attributes
     * @return array<int, array{original: float, final: float}> keyed by product id
     */
    public function figuresFor(iterable $products, int $customerGroupId): array
    {
        $audience = $this->audienceGroups->forGroup($customerGroupId);
        $priced = [];

        foreach ($products as $product) {
            if ($product instanceof Product && PricedProductTypes::includes($product->getTypeId())) {
                $priced[] = $product;
            }
        }

        if ($audience !== null) {
            $this->loadMissingAudiencePrices($priced, $audience['audience']);
        }

        $excluded = $audience === null ? [] : $this->excludedIds($audience, $priced);
        $figures = [];

        foreach ($priced as $product) {
            $productId = (int) $product->getId();
            $resolved = $this->figures(
                $product,
                $this->source($product),
                $audience['audience'] ?? null,
                $audience === null || isset($excluded[$productId]) ? 0.0 : $audience['discount']
            );

            if ($resolved !== null) {
                $figures[$productId] = $resolved;
            }
        }

        return $figures;
    }

    /**
     * THE RULE, applied to one product's catalogue values.
     *
     * @param array<string, mixed> $source
     * @param string|null $accountType null for a retail group
     * @return array{original: float, final: float}|null null without a usable list price
     */
    private function figures(Product $product, array $source, ?string $accountType, float $discountPercent): ?array
    {
        $original = $this->floatOrNull($source['price']);

        if ($original === null || $original <= 0.0) {
            return null;
        }

        $audiencePrice = $accountType === null
            ? null
            : $this->floatOrNull($product->getData(Audience::priceAttribute($accountType)));

        // An audience price at or below zero is a blank keyed as 0, not a
        // free product: it is treated as "no audience price".
        if ($audiencePrice !== null && $audiencePrice <= 0.0) {
            $audiencePrice = null;
        }

        // A B2B AUDIENCE NEVER GETS THE RETAIL OFFER (client rule,
        // 2026-12-06): its special is its own audience price, and without one
        // it falls back to the ORIGINAL list price — not to the retail
        // special, which is a promotion aimed at the public. Only a retail
        // group (no account type) buys at the retail special.
        $special = $accountType === null ? $this->activeRetailSpecial($source) : $audiencePrice;

        return [
            'original' => $original,
            'final' => $this->calculator->finalPrice($original, $special, $discountPercent),
        ];
    }

    /**
     * Puts the audience price on products whose collection did not select it,
     * in one query per store (Model\ResourceModel\AudiencePrice). Without it
     * such a product had "no audience price" and was priced from the list
     * price — so a home-page rail or a cart line could disagree with the
     * product page. A product with no value gets an explicit null, so the
     * same object is never looked up twice.
     *
     * @param Product[] $products
     */
    private function loadMissingAudiencePrices(array $products, string $accountType): void
    {
        $attribute = Audience::priceAttribute($accountType);
        $missing = [];

        foreach ($products as $product) {
            if (!$product->hasData($attribute) && $product->getId()) {
                $missing[(int) $product->getStoreId()][(int) $product->getId()][] = $product;
            }
        }

        foreach ($missing as $storeId => $byId) {
            $values = $this->audiencePrices->forProducts($attribute, array_keys($byId), $storeId);

            foreach ($byId as $productId => $sameProduct) {
                foreach ($sameProduct as $product) {
                    $product->setData($attribute, $values[$productId] ?? null);
                }
            }
        }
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
