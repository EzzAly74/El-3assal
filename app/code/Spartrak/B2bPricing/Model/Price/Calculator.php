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
 *   special   = a B2B audience: its own price, or none (→ the original);
 *               a retail shopper: the retail special while its window is open
 *   effective = the special when it is actually lower, otherwise the original
 *   final     = effective, less the tier's percentage
 *
 * WHAT IS SHOWN STRUCK: ALWAYS THE ONE LIST PRICE
 * ===============================================
 * Client rule (2026-12-06): every shopper — retail, company, distributor,
 * tiered or not — sees the single list price struck through («قبل الخصم») and
 * what they actually pay beside it («بعد الخصم»). There is one original price
 * and three specials (retail, company, distributor); the audience price is a
 * special against the list price, never a replacement for it. The earlier
 * "business price alone, struck only under a tier" reading is withdrawn, so
 * there is no separate "reference" figure any more: the original IS what is
 * struck, in PHP (Projector leaves `price` alone) and in SQL (the index's
 * original-price column is the list price).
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
