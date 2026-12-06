<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Price;

/**
 * THE FORMULA, in PHP.
 *
 * The price-index modifier holds the same formula in SQL, because a price
 * that is not in catalog_product_index_price is invisible to price sorting,
 * the layered-navigation filter and the price facet. Two expressions of one
 * rule is a risk, and it is taken deliberately — the alternative is a
 * per-product PHP calculation on every listing — so the rule is written down
 * ONCE here, in the smallest possible form, and an integration test compares
 * the two over a matrix of products and groups.
 *
 *   original  = the list price, `price`, the same for every shopper
 *   special   = this audience's own price when it has one, otherwise the
 *               retail special while its window is open
 *   effective = the special when it is actually lower, otherwise the original
 *   final     = effective, less the tier's percentage
 *   reference = what the B2B shopper sees struck: the audience price when it
 *               has one, otherwise the list price (see reference())
 *
 * The caller decides which figures those are (Observer\ProjectB2bPrices in
 * PHP, Model\Indexer\Price\B2bPriceModifier in SQL); this class only knows
 * the arithmetic, which is why it did not change when the six prices became
 * four.
 *
 * The tier discount is last (the client's rule), so it compounds on a special
 * rather than competing with it: 100 → special 80 → gold 20% → 64.
 *
 * FOUR DECIMALS, NOT TWO
 * ======================
 * catalog_product_index_price stores four, and Magento's own tier-price
 * expression rounds to four. Rounding to two here would make the runtime
 * price differ from the indexed one in the fourth decimal — enough for a
 * sorted listing and a product page to disagree about which of two products
 * is cheaper, and enough for the parity test to fail for a reason that has
 * nothing to do with the rule.
 */
class Calculator
{
    public const SCALE = 4;

    /**
     * The price a B2B shopper sees as the product's own price: the one a tier
     * discount is struck against, and the only one shown without a tier.
     *
     * Figma's B2B prices frames (desktop 1605:115537 / 1606:124871, mobile
     * 1615:138542 / 1615:139179): an approved company sees ONE price, its
     * business price, with no struck list price and no badge; a company in a
     * tier sees that business price struck and the tier price beside it. So
     * the business price is the base, not a special against the list price.
     *
     * No audience price for this product (or one keyed in at or above the
     * list price) leaves the list price as the base, and the shopper buys on
     * retail terms, retail special included.
     */
    public function reference(float $original, ?float $audiencePrice): float
    {
        if ($audiencePrice === null || $audiencePrice <= 0.0 || $audiencePrice >= $original) {
            return $original;
        }

        return $audiencePrice;
    }

    /**
     * The price in force before any tier discount.
     *
     * A special that is higher than the original is ignored rather than
     * honoured: "special" means a reduction, and a mis-keyed one must not
     * raise the price a customer is charged.
     */
    public function effective(float $original, ?float $activeSpecial): float
    {
        if ($activeSpecial === null || $activeSpecial >= $original) {
            return $original;
        }

        return $activeSpecial;
    }

    /**
     * @param float $percent 0–100; anything outside is clamped rather than
     *                       trusted, because this runs on every product render
     *                       and a corrupt tier row must not produce a negative
     *                       price or a free order.
     */
    public function applyDiscount(float $price, float $percent): float
    {
        if ($percent <= 0.0) {
            return round($price, self::SCALE);
        }

        $percent = min($percent, 100.0);

        return round($price * (1 - $percent / 100), self::SCALE);
    }

    /**
     * The whole rule in one call, for callers that have both halves.
     */
    public function finalPrice(float $original, ?float $activeSpecial, float $discountPercent): float
    {
        return $this->applyDiscount($this->effective($original, $activeSpecial), $discountPercent);
    }
}
