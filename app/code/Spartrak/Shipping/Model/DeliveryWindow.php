<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Shipping\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * How long a shipping method takes, as a range of working days.
 *
 * ===========================================================================
 * WHY THIS IS A SERVICE AND NOT A STRING IN THE CARRIER
 * ===========================================================================
 * Figma writes the window as "٥–٧ أيام عمل" and "١–٣ أيام عمل" (551:9689 /
 * 551:9706). It is tempting to store that whole sentence as the method title
 * and be done — and it would be wrong twice over.
 *
 * It is CONTENT, so it belongs to the merchant (CLAUDE.md §7): the range moves
 * with the courier contract, and changing it must not require a developer. And
 * it is DATA, not a phrase: the storefront renders it inside a specific type
 * ramp, the English store needs "5–7 working days" rather than a transliterated
 * Arabic string, and the order confirmation may want to render the same range
 * as a date. A baked sentence can do none of that.
 *
 * So the merchant configures two integers per method and the presentation layer
 * decides how to say it. This class is the one place that knows where those
 * integers live, and it is consumed by BOTH the carrier and the plugin that
 * publishes them to the checkout — so the config path is written down once.
 */
class DeliveryWindow
{
    /**
     * ===========================================================================
     * THE CARRIER IS A PARAMETER, NOT A CONSTANT
     * ===========================================================================
     * This path used to be hardcoded to `carriers/spartrak/…`, and the class
     * read as "how long does the SpareTrak courier take". That is one carrier's
     * answer to a question every fulfilment channel has:
     *
     *   carriers/spartrak/standard_days_min|max        شحن عادي
     *   carriers/spartrak/express_days_min|max         شحن اكسبريس
     *   carriers/spartrak_branch/branch_days_min|max   استلام من الفرع
     *   carriers/spartrak_depot/depot_days_min|max     استلام من الموقف
     *
     * The pickup fields are declared by Spartrak_PickupLocation's own
     * system.xml, next to that carrier's price and title, which is where a
     * merchant looks for them.
     *
     * Still one shape and one naming rule, stated here and nowhere else — so a
     * carrier opts in by declaring two integers under its own group, and
     * nothing has to be told about it.
     *
     * ===========================================================================
     * THIS IS THE CHECKOUT ROW'S WINDOW, NOT THE ORDER'S ARRIVAL DATE
     * ===========================================================================
     * Its one consumer is Plugin\AddDeliveryWindow, which publishes it to the
     * shipping step so each method's card can print `٥-٧ أيام عمل`. It is
     * what a shopper COMPARES BEFORE CHOOSING, so it necessarily differs per
     * method — express would be pointless otherwise.
     *
     * Model\EstimatedArrival used to read it too, and no longer does. The
     * `مقدر الوصول` date on a PLACED order is one figure for every
     * order, set once at Delivery Methods > Estimated Arrival. Deriving it from
     * here meant the order page silently printed nothing for any method whose
     * two fields nobody had filled, and tied a promise on the order page to a
     * label on the checkout row.
     */
    private const PATH = 'carriers/%s/%s_days_%s';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * The configured window for one carrier's method, or null when it is not set.
     *
     * Null rather than a guessed default: a merchant who has not stated a
     * window has not made a promise, and inventing one on their behalf is the
     * kind of thing that ends up in a dispute. The storefront simply omits the
     * line when this returns null — which is also what a third-party carrier
     * that knows nothing about these fields gets.
     *
     * @param string $carrierCode e.g. 'spartrak', 'spartrak_branch'
     * @param string $methodCode e.g. 'standard', 'express', 'branch'
     * @param int|string|null $store
     * @return array{min: int, max: int}|null
     */
    public function get(string $carrierCode, string $methodCode, $store = null): ?array
    {
        if ($carrierCode === '' || $methodCode === '') {
            return null;
        }

        $min = $this->read($carrierCode, $methodCode, 'min', $store);
        $max = $this->read($carrierCode, $methodCode, 'max', $store);

        if ($min === null || $max === null) {
            return null;
        }

        // A merchant who types 7 and 5 means the same thing as 5 and 7; the
        // storefront should not have to render a backwards range to punish a
        // typo.
        return $min <= $max
            ? ['min' => $min, 'max' => $max]
            : ['min' => $max, 'max' => $min];
    }

    /**
     * @param int|string|null $store
     */
    private function read(string $carrierCode, string $methodCode, string $bound, $store): ?int
    {
        $value = $this->scopeConfig->getValue(
            sprintf(self::PATH, $carrierCode, $methodCode, $bound),
            ScopeInterface::SCOPE_STORE,
            $store
        );

        if ($value === null || $value === '') {
            return null;
        }

        $days = (int) $value;

        // Zero or negative days is not a window, it is an unset field with
        // something odd in it.
        return $days > 0 ? $days : null;
    }
}
