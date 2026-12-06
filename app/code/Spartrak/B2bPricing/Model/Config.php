<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * How the automatic tiers decide who qualifies.
 *
 * WHY THE METRIC IS ONE GLOBAL SETTING AND THE RANGES ARE PER TIER
 * ================================================================
 * If each tier could pick its own metric, two tiers' bands would no longer
 * be comparable — "50,000 to 100,000 pounds" and "5 to 10 orders" cannot be
 * checked for overlap — and the overlap rule is the only thing that makes
 * automatic assignment unambiguous. One metric, many bands, keeps the
 * question answerable.
 *
 * Everything here is global scope. A customer account belongs to a website,
 * but their tier follows their total trade with the business, and splitting
 * that per store view would mean the same company qualifying on one
 * storefront and not another.
 */
class Config
{
    public const XML_METRIC = 'spartrak_b2b/tier_qualification/metric';

    public const XML_WINDOW_MONTHS = 'spartrak_b2b/tier_qualification/window_months';

    public const XML_ORDER_STATES = 'spartrak_b2b/tier_qualification/order_states';

    public const XML_BUSINESS_DEFAULT_QTY = 'spartrak_b2b/storefront_pricing/default_qty';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function metric(): string
    {
        $metric = (string) $this->scopeConfig->getValue(self::XML_METRIC);

        return QualifyingMetric::isValid($metric) ? $metric : QualifyingMetric::ORDER_TOTAL;
    }

    /**
     * How far back the metric looks, in months. Zero means the customer's
     * whole history.
     */
    public function windowMonths(): int
    {
        $months = (int) $this->scopeConfig->getValue(self::XML_WINDOW_MONTHS);

        return max(0, $months);
    }

    /**
     * The order states that count towards the metric.
     *
     * Empty is a real answer and a dangerous one — nothing would qualify and
     * the next run would demote every customer — so the recalculation
     * refuses to run on an empty list rather than acting on it. See
     * Tier\Recalculator.
     *
     * @return string[]
     */
    public function qualifyingOrderStates(): array
    {
        $raw = (string) $this->scopeConfig->getValue(self::XML_ORDER_STATES);

        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    /**
     * The quantity a business shopper's product page starts at (Figma: 25 on
     * every approved B2B frame). A prefill, not a minimum: an enforced
     * minimum is Magento's own per-group "Minimum Qty Allowed in Shopping
     * Cart", which this does not duplicate. Website scope, unlike the tier
     * settings above: it is a storefront presentation choice.
     */
    public function businessDefaultQty(int|string|null $websiteId = null): int
    {
        $qty = (int) $this->scopeConfig->getValue(
            self::XML_BUSINESS_DEFAULT_QTY,
            ScopeInterface::SCOPE_WEBSITE,
            $websiteId
        );

        return max(1, $qty);
    }
}
