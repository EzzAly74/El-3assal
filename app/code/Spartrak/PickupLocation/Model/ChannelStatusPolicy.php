<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Model;

use Magento\Sales\Api\Data\OrderInterface;

/**
 * Which fulfilment statuses belong to which channel.
 *
 * ===========================================================================
 * THE DEFECT THIS CLOSES
 * ===========================================================================
 * Every Spartrak status was offered on every order. A `استلام من الموقف` order
 * was moved to its "ready" station with `Ready for collection at the branch` —
 * the branch channel's status — because nothing said that status was not its
 * own, and the admin's dropdown, the order grid and the history all then
 * described a station order as sitting at a branch.
 *
 * ===========================================================================
 * THE RULE
 * ===========================================================================
 * Stations 0, 1 and 3 (awaiting approval, packed, delivered) are shared: "we
 * have it", "it is packed" and "it reached the customer" mean the same thing
 * however it travels. Station 2 is where the channels genuinely differ:
 *
 *   شحن                              OUT_FOR_DELIVERY   (in a courier's vehicle)
 *   استلام من الفرع                   READY_FOR_PICKUP   (on a branch shelf)
 *   استلام من الموقف, with a driver    OUT_FOR_DELIVERY   (with a named driver;
 *                                                       the consignment gate
 *                                                       still applies)
 *   استلام من الموقف, without a driver READY_AT_STATION   (waiting at the station)
 *
 * "With a driver" is ConsignmentPolicy's answer — the operator's `Parcels
 * travel with a driver` flag — the same authority the driver card, the
 * dispatch gate and the tracking rail use.
 *
 * Consumed by Plugin\Sales\FilterStatusesByChannel: the admin's status dropdown
 * offers only the order's own statuses, so a foreign one is simply never
 * there to pick (business decision: no error message, just the right list).
 */
class ChannelStatusPolicy
{
    private const SHARED = [
        DeliveryStatus::AWAITING_APPROVAL,
        DeliveryStatus::PACKED,
        DeliveryStatus::DELIVERED,
    ];

    public function __construct(
        private readonly FulfilmentChannel $channel,
        private readonly ConsignmentPolicy $consignmentPolicy
    ) {
    }

    /**
     * The one station-2 status this order's channel uses.
     */
    public function getReadyStatus(OrderInterface $order): string
    {
        return match ($this->channel->get($order)) {
            PickupType::BRANCH => DeliveryStatus::READY_FOR_PICKUP,
            PickupType::DEPOT => $this->consignmentPolicy->isSelfCollectDepot($order)
                ? DeliveryStatus::READY_AT_STATION
                : DeliveryStatus::OUT_FOR_DELIVERY,
            default => DeliveryStatus::OUT_FOR_DELIVERY,
        };
    }

    /**
     * May this order carry this status? Any non-Spartrak status (core's
     * pending, processing, complete…) is not this policy's business: true.
     *
     * A Spartrak status must also be legal in the order's CURRENT state by
     * Model\DeliveryStatus's own table. The database assignment can be wider
     * than that table — an assignment is only ever added, never removed (see
     * Setup\DeliveryStatusInstaller) — so without this, narrowing a status in
     * code would leave it on offer in the dropdown regardless.
     */
    public function isAllowed(OrderInterface $order, string $status): bool
    {
        if (!DeliveryStatus::isSpartrakStatus($status)) {
            return true;
        }

        if (!DeliveryStatus::isAllowedInState($status, (string) $order->getState())) {
            return false;
        }

        return in_array($status, self::SHARED, true) || $status === $this->getReadyStatus($order);
    }
}
