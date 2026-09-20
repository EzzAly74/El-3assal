<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\ViewModel;

use Magento\Framework\Phrase;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Spartrak\PickupLocation\Model\FulfilmentChannel;
use Spartrak\PickupLocation\Model\LocationCatalog;
use Spartrak\PickupLocation\Model\OrderDestination;
use Spartrak\PickupLocation\Model\PickupType;

/**
 * "Where is this order being collected from?" - asked by the success page, the
 * customer's order page and the admin order view.
 *
 * A thin view-model face over two models that do the actual thinking:
 *
 *   Model\FulfilmentChannel      WHICH CHANNEL - delivery, branch or depot -
 *                                derived from core's own `shipping_method`
 *   Model\OrderDestination       WHICH PLACE - the customer's checkout
 *                                snapshot, or the destination the dispatcher
 *                                recorded when that snapshot never landed or
 *                                the station proved unreachable
 *
 * ===========================================================================
 * WHAT CHANGED, AND WHY IT MATTERED
 * ===========================================================================
 * This class used to answer "is this a pickup?" from the SNAPSHOT alone, and
 * every getter short-circuited to null when `spartrak_pickup_type` was empty.
 * A depot order whose snapshot had not landed therefore reported itself as a
 * home delivery, and the consequence was severe rather than cosmetic: the admin
 * "Station consignment" form is gated on this answer, so the ONE screen where a
 * dispatcher records the driver the customer needs did not render at all. The
 * feature disappeared in exactly the case that needed it.
 *
 * The channel now comes from the carrier, which core writes on every order and
 * this module cannot fail to populate. A missing destination is reported as
 * such (`hasDestination()`) rather than being allowed to change the answer —
 * and it is now FIXABLE, which the first version of this class had no way to
 * express.
 *
 * A view model rather than a block because it carries no markup and every
 * consumer already has its own block hierarchy (CLAUDE.md section 8: consume
 * view models, do not duplicate logic).
 */
class OrderPickup implements ArgumentInterface
{
    public function __construct(
        private readonly FulfilmentChannel $channel,
        private readonly OrderDestination $destination,
        // The live branch record, for getPhone() alone — see that method for
        // why a telephone number is the one field here that must not be a
        // snapshot. The catalogue is cached and tag-invalidated, so this costs
        // a cache read rather than a query.
        private readonly LocationCatalog $locationCatalog
    ) {
    }

    public function isPickup(?OrderInterface $order): bool
    {
        return $this->channel->isPickup($order);
    }

    /**
     * 'branch' or 'depot', or null for a home delivery.
     *
     * Null still means "not a pickup", as it always did — but it now means it
     * because the CARRIER is a delivery carrier, not because a column this
     * module owns happened to be empty.
     */
    public function getType(?OrderInterface $order): ?string
    {
        $channel = $this->channel->get($order);

        return $channel === FulfilmentChannel::DELIVERY ? null : $channel;
    }

    public function isBranch(?OrderInterface $order): bool
    {
        return $this->channel->isBranch($order);
    }

    public function isDepot(?OrderInterface $order): bool
    {
        return $this->channel->isDepot($order);
    }

    /**
     * The location's name — the customer's checkout choice, or the destination
     * the dispatcher recorded in its place. See Model\OrderDestination for the
     * precedence and for why the customer's own snapshot is never overwritten.
     *
     * Callers must handle null on a pickup order. It is not "no pickup" — it is
     * "we know they are collecting and nobody knows where", which is an
     * operational problem with a human fix, and the admin says so out loud and
     * offers the field that fixes it.
     */
    public function getName(?OrderInterface $order): ?string
    {
        return $this->destination->getName($order);
    }

    public function getAddress(?OrderInterface $order): ?string
    {
        return $this->destination->getAddress($order);
    }

    public function getLocationId(?OrderInterface $order): ?int
    {
        return $this->destination->getLocationId($order);
    }

    /**
     * The number to ring about THIS collection — the branch's own.
     *
     * ===========================================================================
     * TWO REPORTED DEFECTS, ONE CAUSE
     * ===========================================================================
     * The order page's destination panel printed
     * `$order->getShippingAddress()->getTelephone()` whatever the channel. On a
     * collection order that address is synthesised from the chosen location by
     * Plugin\Checkout\ApplyPickupLocation, which deliberately PRESERVES the
     * customer's own contact details onto it so the parcel has a person's name
     * and number attached for the people handling it.
     *
     * Correct for a manifest; wrong on the screen. Under the heading
     * `فرع الاستلام`, beneath the branch's name and street, the shopper was
     * shown THEIR OWN mobile number — a phone number that looks like the
     * branch's and rings the person reading it.
     *
     *   BRANCH  the branch's `phone` column, which the admin already maintains
     *           (db_schema.xml) and which the checkout list already publishes.
     *   DEPOT   nothing. A `موقف` is a public transport station, not a counter
     *           of ours; there is no number that belongs to it and the schema
     *           has never had a column for one. When a depot order is with a
     *           driver there IS somebody to ring, and the consignment card
     *           above already carries that number under `رقم السائق`.
     *
     * ===========================================================================
     * LIVE, NOT SNAPSHOTTED — AND THAT IS THE POINT OF A PHONE NUMBER
     * ===========================================================================
     * The name and the address on an order are snapshots, because an order is a
     * financial record and must still read correctly after a branch is renamed
     * (see db_schema.xml). A telephone number is not that kind of fact: it is an
     * instruction to do something NOW, and the only useful answer is the number
     * that rings today. So it is looked up against the live record, by the id
     * the order carries, and is simply absent for a branch that has since been
     * removed or has no number on file.
     *
     * Through OrderDestination's effective location id, so a consignment that
     * redirected the order to another place gives that place's number rather
     * than the one the customer originally chose.
     */
    public function getPhone(?OrderInterface $order): ?string
    {
        if (!$this->channel->isBranch($order)) {
            return null;
        }

        $locationId = $this->destination->getLocationId($order);

        if ($locationId === null) {
            return null;
        }

        $branch = $this->locationCatalog->getBranchById($locationId);
        $phone = $branch !== null ? trim((string) ($branch['phone'] ?? '')) : '';

        return $phone !== '' ? $phone : null;
    }

    /**
     * Do we know where this order is going?
     *
     * This REPLACED `hasLocationSnapshot()`, and the difference is the whole
     * point. That method asked whether the CHECKOUT snapshot had landed — a
     * question whose answer can never change once it is false, because nothing
     * rewrites a placed order's address. So the dispatcher's panel showed
     * "the destination station is missing from this order" for ever, with no
     * way to resolve it, on precisely the orders that most needed resolving.
     */
    public function hasDestination(?OrderInterface $order): bool
    {
        return $this->destination->isKnown($order);
    }

    /**
     * Was the destination CHANGED from the one the customer chose, rather than
     * recorded into a blank? A redirect, not a repair.
     */
    public function isDestinationRedirected(?OrderInterface $order): bool
    {
        return $this->destination->isRedirected($order);
    }

    /**
     * The station the customer chose at checkout, whether or not it is still
     * where the order is going.
     */
    public function getOriginalDestinationName(?OrderInterface $order): ?string
    {
        return $this->destination->getOriginalName($order);
    }

    /**
     * Why the destination was recorded or changed, as the dispatcher wrote it.
     */
    public function getDestinationReason(?OrderInterface $order): ?string
    {
        return $this->destination->getReason($order);
    }

    /**
     * The heading a shopper should read above the location.
     *
     * Three labels, not two. "Collect from branch" and "collect from a
     * transport station" are genuinely different promises — one is a counter of
     * ours, the other a public station the shopper travels to and meets a
     * stranger at — and the success page is where a shopper finds out whether
     * they understood what they bought.
     */
    public function getLabel(?OrderInterface $order): ?string
    {
        return match ($this->getType($order)) {
            PickupType::BRANCH, PickupType::DEPOT => (string) $this->channel->getLabel($order),
            default => null,
        };
    }

    /**
     * The heading for the panel naming WHERE the order goes — three answers,
     * one per channel. Exposed here so consumers need one dependency and not
     * two; the wording itself belongs to FulfilmentChannel.
     */
    public function getDestinationHeading(?OrderInterface $order): Phrase
    {
        return $this->channel->getDestinationHeading($order);
    }
}
