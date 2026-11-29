<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Observer;

use Magento\Catalog\Model\Product;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Spartrak\B2bPricing\Model\Price\Audience;
use Spartrak\B2bPricing\Model\Price\AudienceGroups;
use Spartrak\B2bPricing\Model\Price\Calculator;
use Spartrak\B2bPricing\Model\Price\PricedProductTypes;
use Spartrak\B2bPricing\Model\Tier\Exclusions;

/**
 * Puts the shopper's own prices onto the product, so every price-rendering
 * surface downstream is unmodified Magento.
 *
 * WHY PROJECT THE ATTRIBUTES INSTEAD OF PLUGGING INTO THE PRICING POOL
 * ====================================================================
 * The alternatives are several plugins — on RegularPrice, on SpecialPrice, on
 * Type\Price::getBasePrice and on getFinalPrice — each one a separate place
 * to get right and to re-check on every Magento upgrade. Setting
 * `special_price` on the product instead means:
 *
 *   RegularPrice::getValue()      reads $product->getPrice()         ✓
 *   SpecialPrice::getSpecialPrice() reads $product->getSpecialPrice() ✓
 *   Type\Price::getFinalPrice()   reads both                          ✓
 *   the quote item, the totals, the minicart, the order               ✓
 *
 * — all of it native, with nothing overridden. (Both reads verified in
 * 2.4.8: Catalog/Pricing/Price/RegularPrice.php:30 and SpecialPrice.php:74.)
 *
 * WHY THE RESOLVED FIGURE LANDS IN special_price AND NEVER IN price
 * =================================================================
 * There is one list price and everybody sees it. Writing the business figure
 * into `price` would hide the discount: the product page would show one
 * number and no sign that anything had come off. Writing it into
 * `special_price` gives the strike-through for free — the list price crossed
 * out, what this account pays beside it — which is exactly what the design
 * does for a retail special, and it needs no new template.
 *
 * COST FOR A RETAIL SHOPPER
 * =========================
 * One array lookup against a cached map, then return. No query, no
 * calculation, nothing written. That matters because the majority of
 * sessions are retail and this runs on every product load.
 */
class ProjectB2bPrices implements ObserverInterface
{
    public function __construct(
        private readonly CustomerSession $customerSession,
        private readonly AudienceGroups $audienceGroups,
        private readonly Calculator $calculator,
        private readonly Exclusions $exclusions,
        private readonly TimezoneInterface $localeDate
    ) {
    }

    public function execute(Observer $observer): void
    {
        $audience = $this->audienceGroups->forGroup((int) $this->customerSession->getCustomerGroupId());

        if ($audience === null) {
            return;
        }

        $products = [];

        foreach ($this->products($observer) as $product) {
            if (PricedProductTypes::includes($product->getTypeId())) {
                $products[] = $product;
            }
        }

        if ($products === []) {
            return;
        }

        $excluded = $this->excludedIds($audience, $products);

        foreach ($products as $product) {
            $this->project(
                $product,
                $audience['audience'],
                isset($excluded[(int) $product->getId()]) ? 0.0 : $audience['discount']
            );
        }
    }

    /**
     * Which of the products on this page the tier does not discount.
     *
     * Asked ONCE for the whole page rather than per product: a category
     * listing would otherwise be thirty queries. And not asked at all for a
     * customer with no tier or no discount, which is every retail shopper
     * and every untiered business account.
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
     * The event carries either one product or a whole collection; both
     * surfaces need the same treatment, and nothing else about them differs.
     *
     * @return iterable<Product>
     */
    private function products(Observer $observer): iterable
    {
        $event = $observer->getEvent();

        $product = $event->getData('product');
        if ($product instanceof Product) {
            return [$product];
        }

        $collection = $event->getData('collection');
        if ($collection !== null && is_iterable($collection)) {
            return $collection;
        }

        return [];
    }

    private function project(Product $product, string $accountType, float $discountPercent): void
    {
        // ONE LIST PRICE FOR EVERYBODY, and it is left exactly as it is.
        // `price` is what RegularPrice renders and what gets struck through,
        // whoever is looking, so this observer never writes to it.
        $original = $this->floatOrNull($product->getData('price'));

        if ($original === null || $original <= 0.0) {
            // A product with no usable price at all. Leaving it untouched is
            // the only honest option: inventing 0 would make it free.
            return;
        }

        // AN AUDIENCE PRICE *IS* THAT AUDIENCE'S SPECIAL, and it REPLACES the
        // retail offer rather than competing with it: a price negotiated with
        // a distributor must not be moved by a promotion aimed at the public.
        // With no audience price the business account simply shops on retail
        // terms, special included. The index modifier makes the same
        // distinction, in SQL.
        $special = $this->floatOrNull($product->getData(Audience::priceAttribute($accountType)))
            ?? $this->activeRetailSpecial($product);

        // Calculator::effective() drops a "special" that is not lower, so an
        // audience price keyed in ABOVE the list price is ignored rather than
        // charged — a business account never pays more than the public.
        $final = $this->calculator->finalPrice($original, $special, $discountPercent);

        if ($final < $original) {
            $product->setData('special_price', $final);
            // The window has already been evaluated, in this shopper's store
            // and timezone. Clearing the dates is what tells Magento's own
            // SpecialPrice that the figure it is looking at is in force —
            // leaving the retail special's dates there would make it
            // re-evaluate a window that no longer describes the value.
            $product->setData('special_from_date', null);
            $product->setData('special_to_date', null);
        } else {
            $product->setData('special_price', null);
        }
    }

    /**
     * The retail special, but only while its window is open.
     *
     * Only the retail special has a window: a B2B price is a negotiated net
     * figure with no schedule, which is why this feature adds two attributes
     * rather than eight. See Model\Price\Audience.
     */
    private function activeRetailSpecial(Product $product): ?float
    {
        $special = $this->floatOrNull($product->getData('special_price'));

        if ($special === null) {
            return null;
        }

        $inWindow = $this->localeDate->isScopeDateInInterval(
            null,
            $product->getData('special_from_date'),
            $product->getData('special_to_date')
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
