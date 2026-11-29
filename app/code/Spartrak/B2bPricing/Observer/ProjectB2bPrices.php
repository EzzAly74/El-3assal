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
 * to get right and to re-check on every Magento upgrade. Setting `price` and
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
 * WHY THE TIER DISCOUNT LANDS IN special_price RATHER THAN IN price
 * =================================================================
 * Writing the discounted figure into `price` would hide the discount: the
 * product page would show one number and no indication that anything had come
 * off. Writing it into `special_price` gives the strike-through for free —
 * the audience's original price crossed out, the discounted one beside it —
 * which is what the design does for a retail special, and it needs no new
 * template.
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
        $audiencePrice = $this->floatOrNull($product->getData(Audience::priceAttribute($accountType)));

        if ($audiencePrice !== null) {
            $original = $audiencePrice;
            $special = $this->activeSpecial(
                $product,
                Audience::specialPriceAttribute($accountType),
                Audience::specialFromAttribute($accountType),
                Audience::specialToAttribute($accountType)
            );
        } else {
            // THE FALLBACK IS ALL-OR-NOTHING. No audience price means this
            // product has no B2B price list, so the retail price AND its
            // special both apply. An audience price with no audience special
            // does NOT borrow the retail one — a retail promotion must never
            // undercut a negotiated price. The index modifier makes the same
            // distinction, in SQL.
            $original = $this->floatOrNull($product->getData('price'));
            $special = $this->activeSpecial(
                $product,
                'special_price',
                'special_from_date',
                'special_to_date'
            );
        }

        if ($original === null || $original <= 0.0) {
            // A product with no usable price at all. Leaving it untouched is
            // the only honest option: inventing 0 would make it free.
            return;
        }

        $final = $this->calculator->finalPrice($original, $special, $discountPercent);

        $product->setData('price', $original);

        if ($final < $original) {
            $product->setData('special_price', $final);
            // The window has already been evaluated, in this shopper's store
            // and timezone. Clearing the dates is what tells Magento's own
            // SpecialPrice that the figure it is looking at is in force —
            // leaving the audience's dates there would make it re-evaluate a
            // window that no longer describes the value.
            $product->setData('special_from_date', null);
            $product->setData('special_to_date', null);
        } else {
            $product->setData('special_price', null);
        }
    }

    private function activeSpecial(
        Product $product,
        string $specialAttribute,
        string $fromAttribute,
        string $toAttribute
    ): ?float {
        $special = $this->floatOrNull($product->getData($specialAttribute));

        if ($special === null) {
            return null;
        }

        $inWindow = $this->localeDate->isScopeDateInInterval(
            null,
            $product->getData($fromAttribute),
            $product->getData($toAttribute)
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
