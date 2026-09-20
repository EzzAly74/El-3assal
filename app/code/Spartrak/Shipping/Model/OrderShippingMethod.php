<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Shipping\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * WHICH CARRIER, AND WHICH OF ITS METHODS, IS THIS ORDER TRAVELLING ON?
 *
 * ===========================================================================
 * THE REPORTED DEFECT: `مقدر الوصول` WAS MISSING FROM EVERY COLLECTION ORDER
 * ===========================================================================
 * `sales_order.shipping_method` stores one string, `<carrier>_<method>`, and
 * core offers `Order::getShippingMethod(true)` to take it apart:
 *
 *     list($carrierCode, $method) = explode('_', $shippingMethod, 2);
 *
 * That is correct only for carrier codes with no underscore in them. Both of
 * this storefront's pickup carriers have one, so `spartrak_depot_depot` came
 * back as carrier `spartrak`, method `depot_depot` — a pair that matches no
 * configuration at all. Model\EstimatedArrival looked up
 * `carriers/spartrak/depot_depot_days_max`, found nothing, and returned null,
 * so the account page printed no arrival date for any branch or depot order
 * while printing one correctly for every courier order. It looked like working
 * code, and its own docblock asserted that core's splitter handled this.
 *
 * ===========================================================================
 * THE SPLIT IS A PREFIX MATCH AGAINST THE CARRIERS THAT EXIST
 * ===========================================================================
 * A `shipping_method` is built as `$carrier . '_' . $method` — by
 * Magento\Quote\Model\Quote\Address\Rate::setCode and by everything else that
 * makes one — so the carrier code is always a prefix. The registered carrier
 * codes are the keys of the `carriers` config group, which is one cached
 * config read and instantiates nothing: reading them through
 * Magento\Shipping\Model\Config::getAllCarriers() would build every carrier
 * model on the platform to learn four strings.
 *
 * THE LONGEST MATCH WINS, and that is not a tie-break nicety — it is the whole
 * point. `spartrak` and `spartrak_depot` are both registered carriers and both
 * prefix `spartrak_depot_depot`; the longer one is the real one. Preferring
 * the shorter would reproduce exactly the bug above.
 *
 * ===========================================================================
 * AN UNREGISTERED CARRIER STILL GETS AN ANSWER
 * ===========================================================================
 * A historic order placed with a carrier since uninstalled, or one written by
 * an integration, matches no key. Rather than returning null — which would
 * lose facts the string plainly carries — it falls back to core's own rule.
 * That answer is no worse than what every caller had before, and for a
 * single-word carrier code it is exactly right.
 */
class OrderShippingMethod
{
    /**
     * The group every shipping carrier registers itself under.
     */
    private const XML_PATH_CARRIERS = 'carriers';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Split an order's stored shipping method into its two parts.
     *
     * Null for a virtual order, which has no shipping method at all — not an
     * error, just an order with nothing to ship.
     *
     * @return array{carrier: string, method: string}|null
     */
    public function forOrder(?OrderInterface $order): ?array
    {
        if ($order === null) {
            return null;
        }

        return $this->split((string) $order->getShippingMethod(), $order->getStoreId());
    }

    /**
     * @param int|string|null $store
     * @return array{carrier: string, method: string}|null
     */
    public function split(?string $shippingMethod, $store = null): ?array
    {
        $shippingMethod = trim((string) $shippingMethod);

        if ($shippingMethod === '' || !str_contains($shippingMethod, '_')) {
            return null;
        }

        $carrier = $this->longestRegisteredCarrierPrefix($shippingMethod, $store);

        if ($carrier !== null) {
            return [
                'carrier' => $carrier,
                'method' => substr($shippingMethod, strlen($carrier) + 1),
            ];
        }

        // See the class header: core's own rule, for a carrier nothing
        // registers any more.
        [$fallbackCarrier, $fallbackMethod] = explode('_', $shippingMethod, 2);

        return ['carrier' => $fallbackCarrier, 'method' => $fallbackMethod];
    }

    /**
     * @param int|string|null $store
     */
    private function longestRegisteredCarrierPrefix(string $shippingMethod, $store): ?string
    {
        $carriers = $this->scopeConfig->getValue(
            self::XML_PATH_CARRIERS,
            ScopeInterface::SCOPE_STORE,
            $store
        );

        if (!is_array($carriers)) {
            return null;
        }

        $longest = null;

        foreach (array_keys($carriers) as $code) {
            $code = (string) $code;

            if ($code === '' || !str_starts_with($shippingMethod, $code . '_')) {
                continue;
            }

            if ($longest === null || strlen($code) > strlen($longest)) {
                $longest = $code;
            }
        }

        return $longest;
    }
}
