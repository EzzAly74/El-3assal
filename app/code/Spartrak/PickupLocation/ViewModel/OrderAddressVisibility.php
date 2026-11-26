<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Sales\Api\Data\OrderAddressInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Spartrak\PickupLocation\Model\FulfilmentChannel;

/**
 * Which address columns the ADMIN order view should draw.
 *
 * ===========================================================================
 * THE REPORTED DEFECT
 * ===========================================================================
 * "in Address Information section, shipping address render the information of
 * depot!!"
 *
 * Exactly so, and it is a display problem rather than a data one. A shopper
 * who chooses `استلام من الموقف` never types an address — Figma's branch and
 * depot frames have no address form at all — so
 * Plugin\Checkout\ApplyPickupLocation synthesises one from the station they
 * picked, because Magento validates a shipping address before it will accept a
 * shipping method and the shipment record is addressed with it. That synthesis
 * is correct and must stay.
 *
 * What is wrong is printing it under the heading "Shipping Address", beside a
 * real billing address, in the section an operator reads to find out where a
 * parcel is going. `موقف السلام, القاهرة, مصر` is a public transport station,
 * not somewhere a courier delivers to, and presenting it as the customer's
 * shipping address invites exactly the mistake it looks like.
 *
 * The order page already carries the truth in its own section: the
 * "Pickup location" panel names the method, the station and its address, and
 * for a `موقف` order the consignment panel below it names the driver. So the
 * shipping column is not carrying information that would be lost — it is
 * carrying the same information in a misleading frame.
 *
 * ===========================================================================
 * WHAT IS HIDDEN, AND WHAT IS DELIBERATELY KEPT
 * ===========================================================================
 *   DELIVERY ORDER   nothing changes. Both columns, exactly as core draws
 *                    them. This class answers `true` twice and the template
 *                    falls through to core's own `getIsVirtual()` gate.
 *
 *   PICKUP ORDER     the SHIPPING column is not drawn.
 *
 *                    The BILLING column is kept, because on a pickup order it
 *                    is usually the one piece of real customer geography on
 *                    the page — the address they have on file, with their own
 *                    telephone and additional phone — and an operator needs it
 *                    to raise an invoice or to chase an order. Hiding the whole
 *                    section would push that into the customer record.
 *
 *   PICKUP ORDER,    the whole section is not drawn.
 *   SYNTHESISED
 *   BILLING          When the shopper's address book was empty,
 *                    ApplyPickupLocation::fillBillingFromPickup() copies the
 *                    STATION's postal fields onto the billing address too —
 *                    core's own "billing defaults to shipping" rule, re-run at
 *                    the only point in the request where the shipping address
 *                    is real. On those orders the billing column is the depot
 *                    as well, so keeping it would preserve nothing and would
 *                    show the misleading address twice.
 *
 * ===========================================================================
 * HOW A SYNTHESISED BILLING ADDRESS IS RECOGNISED
 * ===========================================================================
 * NOT by a marker. fillBillingFromPickup() deliberately writes no
 * `spartrak_pickup_*` columns onto the billing row — those say "this parcel is
 * collected from here", which is a fact about the shipment, and stamping them
 * on billing too would put a second, false pickup record on the order for
 * these very screens to find.
 *
 * So it is recognised by what it IS: the postal fields are compared with the
 * shipping address's. That is not a heuristic over free text — both rows were
 * written from the same `$location` array by the same method, in the same
 * request, so on a synthesised pair they are identical by construction, and on
 * a real billing address they differ in the street at minimum (a shopper's own
 * address is never the station's).
 *
 * CONTACT FIELDS ARE EXCLUDED from the comparison. Both rows carry the
 * customer's own name and telephone, on purpose, so comparing them would make
 * every pickup order look synthesised.
 */
class OrderAddressVisibility implements ArgumentInterface
{
    /**
     * The fields that describe WHERE an address is, as opposed to whose it is.
     *
     * `street` is handled separately because it is an array on the model.
     */
    private const GEOGRAPHY_FIELDS = ['city', 'region_id', 'postcode', 'country_id'];

    public function __construct(
        private readonly FulfilmentChannel $channel
    ) {
    }

    /**
     * Should the "Address Information" section be drawn at all?
     */
    public function isSectionVisible(?OrderInterface $order): bool
    {
        if ($order === null) {
            return false;
        }

        if (!$this->channel->isPickup($order)) {
            return true;
        }

        // A pickup order with a real billing address still has something worth
        // showing; one whose billing was filled in from the station has not.
        return !$this->isBillingSynthesisedFromPickup($order);
    }

    /**
     * Should the "Shipping Address" column be drawn?
     *
     * Core's own `!$order->getIsVirtual()` still applies on top of this and is
     * left in the template where core put it — a virtual order has no shipping
     * address for reasons that have nothing to do with this module.
     */
    public function isShippingAddressVisible(?OrderInterface $order): bool
    {
        return $order !== null && !$this->channel->isPickup($order);
    }

    /**
     * Was the billing address written from the pickup location rather than
     * supplied by the shopper?
     */
    private function isBillingSynthesisedFromPickup(OrderInterface $order): bool
    {
        $billing = $order->getBillingAddress();
        $shipping = $order->getShippingAddress();

        if ($billing === null || $shipping === null) {
            return false;
        }

        if ($this->normaliseStreet($billing) !== $this->normaliseStreet($shipping)) {
            return false;
        }

        foreach (self::GEOGRAPHY_FIELDS as $field) {
            if ($this->normalise($billing->getData($field)) !== $this->normalise($shipping->getData($field))) {
                return false;
            }
        }

        return true;
    }

    /**
     * An order address's street is an array of up to four lines; a synthesised
     * one is a single line. Joined and folded so two rows written from the same
     * source compare equal whichever shape they were saved in.
     */
    private function normaliseStreet(OrderAddressInterface $address): string
    {
        $street = $address->getStreet();

        return $this->normalise(is_array($street) ? implode(' ', $street) : $street);
    }

    /**
     * Fold the incidental differences — case, padding, doubled spaces — that
     * two writes of the same value can pick up on their way into two tables.
     *
     * Anything that is not a scalar reads as empty rather than being coerced:
     * two absent values comparing equal is correct, and `Array` comparing
     * equal to `Array` would not be.
     *
     * @param mixed $value
     */
    private function normalise($value): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $value)));
    }
}
