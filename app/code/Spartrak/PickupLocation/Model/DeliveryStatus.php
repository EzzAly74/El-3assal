<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Model;

use Magento\Sales\Model\Order;

/**
 * The fulfilment stations the storefront's tracking stepper runs on, and the
 * Magento states each one is allowed to stand in.
 *
 * FIVE STATUSES, FOUR STATIONS. `spartrak_out_for_delivery` and
 * `spartrak_ready_for_pickup` are the same point in the journey reached by two
 * different channels — a parcel in a vehicle, or a parcel on a branch shelf —
 * and the rail draws one station for both. See READY_FOR_PICKUP below.
 *
 * ===========================================================================
 * WHY THESE ARE ORDER STATUSES AND NOT DERIVED STATE
 * ===========================================================================
 * The tracker was first built to derive its four stations from Magento's own
 * facts — state `processing`, "does a shipment exist", state `complete`. That
 * reads well and needs no configuration, and it is wrong for this business.
 *
 * BUSINESS.md section 12 (`.claude/elassal-pickup-mawqef-feature.md`) states
 * the rule the other way round: the admin CHANGES THE ORDER'S STATUS to
 * `شحنتك في الطريق اليك`, and that act is the trigger which demands the driver
 * and vehicle details. A status change is a deliberate human decision with a
 * moment attached to it; "a shipment row exists" is not, and cannot be gated.
 *
 * So the four stations are real statuses, created by
 * Setup\Patch\Data\AddDeliveryStatuses and assigned to the states they belong
 * to. Spartrak\CustomerAccount\Model\OrderProgress reads them, and keeps the
 * structural derivation as a FALLBACK so an order moved through Magento's
 * ordinary invoice/ship flow still lands on a sensible station.
 *
 * ===========================================================================
 * WHY EACH STATUS NOW LISTS SEVERAL STATES — AND THE BUG THAT FORCED IT
 * ===========================================================================
 * `spartrak_delivered` used to be assigned to `complete` ALONE. That looks
 * right — "delivered" is a finished order — and it made the last station of
 * the rail unreachable:
 *
 *   Magento's admin builds the status dropdown from
 *   `getStateStatuses($order->getState())`, and
 *   Controller\Adminhtml\Order\AddComment SILENTLY DISCARDS a posted status
 *   that is not assigned to the current state (`getOrderStatus()` returns the
 *   order's existing status instead). An order sitting in `processing` — which
 *   is where every invoiced, unshipped order sits — was therefore offered only
 *   Processing, Suspected Fraud, Packed and Out for delivery. There was no way
 *   to mark it collected, and no error to explain why.
 *
 * A state in Magento is a COMMERCIAL fact (is it paid, is it shipped) and these
 * statuses are a FULFILMENT fact (where are the goods). §2 of the spec is
 * explicit that the two axes are deliberately separate, so a fulfilment station
 * has to be settable in every commercial state it can legitimately coexist
 * with:
 *
 *   awaiting approval   pending_payment, new   before the money is accepted
 *   packed              processing             invoiced, still ours
 *   out for delivery    processing, complete   `complete` because an admin may
 *                                              have created the shipment at
 *                                              dispatch, which flips the state
 *                                              while the goods are still moving
 *   ready for pickup    processing, complete   the branch channel's form of the
 *                                              line above, and settable in the
 *                                              same two states for the same
 *                                              reasons
 *   delivered           processing, complete   `processing` because an order
 *                                              can be collected before anybody
 *                                              raised a shipment — and
 *                                              Observer\CompleteOrderOnCollection
 *                                              then raises one, so the order
 *                                              completes commercially too
 *
 * Nothing is assigned to `canceled`, `closed` or `holded`: those are not
 * fulfilment stations, and §6 handles each of them separately.
 *
 * ===========================================================================
 * NONE OF THEM IS MADE THE DEFAULT FOR ITS STATE
 * ===========================================================================
 * Deliberate. Magento assigns a state's default status at order placement and
 * at every automatic transition, so making `spartrak_awaiting_approval` the
 * default for `new` would change what every order — including ones that never
 * go near a موقف — is stamped with, and any integration matching on `pending`
 * would quietly stop matching.
 *
 * The corollary is that Magento's own state handler stamps a state's DEFAULT
 * status whenever it moves an order between states, which would wipe a
 * fulfilment station the moment an invoice or a shipment was raised. That is
 * what Plugin\Sales\KeepFulfilmentStage exists to prevent.
 */
final class DeliveryStatus
{
    /** بانتظار الموافقة */
    public const AWAITING_APPROVAL = 'spartrak_awaiting_approval';

    /** تم التعبئة */
    public const PACKED = 'spartrak_packed';

    /** شحنتك في الطريق اليك — the status whose gate this module enforces. */
    public const OUT_FOR_DELIVERY = 'spartrak_out_for_delivery';

    /**
     * جاهز للاستلام من الفرع — the BRANCH channel's third station.
     *
     * ===========================================================================
     * WHY IT HAD TO BECOME A STATUS OF ITS OWN
     * ===========================================================================
     * REPORTED DEFECT: `جاهز للاستلام من الفرع` was a label with no status
     * behind it. The storefront was already showing that wording — see
     * Spartrak\CustomerAccount\Model\OrderProgress::CHANNEL_LABELS, which
     * RENAMES station 2 per channel — but the only status an admin could
     * actually set to reach station 2 was OUT_FOR_DELIVERY, "شحنتك في الطريق
     * اليك". So the one sentence a branch shopper needs to read existed only as
     * a translation of a different sentence, and the admin's own dropdown, the
     * order grid, the order emails and every report said the parcel was on its
     * way to a customer who had agreed to walk in and collect it.
     *
     * A station the business acts on is a status (see the class header). This
     * one is exactly that: somebody at the branch puts the parcel on the shelf
     * and says so.
     *
     * IT SHARES STATION 2 WITH OUT_FOR_DELIVERY rather than adding a fifth
     * station — Figma draws four (562:19205) and there are still four. The two
     * are the same point in the journey reached by different channels, which is
     * why the rail's geometry does not change and the labels already did.
     *
     * NO CONSIGNMENT GATE. Observer\RequireConsignmentBeforeDispatch demands a
     * driver and vehicle before OUT_FOR_DELIVERY, and only for DEPOT orders —
     * a branch parcel is not with a driver, there is nobody for the shopper to
     * phone, and there is nothing to record. That gate is untouched and does not
     * reach this status.
     */
    public const READY_FOR_PICKUP = 'spartrak_ready_for_pickup';

    /** تم التوصيل / تم الاستلام */
    public const DELIVERED = 'spartrak_delivered';

    /**
     * ===========================================================================
     * EVERY STATE A PARCEL CAN BE MOVING IN — WHICH IS ALL FOUR OF THEM
     * ===========================================================================
     * REPORTED DEFECT: the admin's status dropdown offered `Awaiting approval`
     * and `Pending` and nothing else on a freshly placed order, so there was no
     * way to mark it packed, dispatched or collected. It looked like the
     * fulfilment vocabulary only existed for InstaPay orders; what it actually
     * tracked was the STATE, and the statuses were assigned to `processing` and
     * `complete` only.
     *
     * That assignment assumed every order is invoiced before it is picked. On
     * this store it is the other way round for a whole payment method: an order
     * paid on collection sits in state `new` with core's `pending` status from
     * the moment it is placed until somebody invoices it — which happens WHEN
     * THE MONEY ARRIVES, i.e. after the parcel has been packed, carried and
     * handed over. The entire fulfilment journey of a cash order therefore
     * happens inside state `new`, and Magento's admin
     * (Controller\Adminhtml\Order\AddComment) silently discards a posted
     * status that is not assigned to the current state, so the rail was
     * unreachable and nothing said why.
     *
     * A state in Magento is a COMMERCIAL fact (is it paid, is it shipped) and
     * these statuses are a FULFILMENT fact (where are the goods). §2 of the spec
     * is explicit that the two axes are deliberately separate — so a fulfilment
     * station has to be settable in EVERY commercial state the goods can be
     * moving in, and the four below are all of them:
     *
     *   new              placed, not yet invoiced — every cash order, all the
     *                    way through to the handover
     *   pending_payment  an offline transfer waiting to be checked
     *   processing       invoiced, still ours
     *   complete         shipped and/or collected; the parcel may still be in a
     *                    vehicle, because an admin may raise the shipment at
     *                    dispatch
     *
     * NOT `canceled`, `closed` or `holded`. Those are not places goods move
     * through — they are ends and pauses — and the tracker reports them as off
     * the rail rather than as a station (Spartrak\CustomerAccount\Model     * OrderProgress::isOffRail).
     *
     * WHAT THIS DOES NOT DO: it does not let an admin dispatch an order the
     * money has not been accepted for. That rule belongs to the consignment
     * panel and its own gate (Model\PaymentApproval,
     * Observer\RequireConsignmentBeforeDispatch), which is where it is stated
     * and where the admin is told about it — not to a dropdown silently missing
     * its options.
     *
     * @var string[]
     */
    private const FULFILMENT_STATES = [
        Order::STATE_NEW,
        Order::STATE_PENDING_PAYMENT,
        Order::STATE_PROCESSING,
        Order::STATE_COMPLETE,
    ];

    /**
     * status code => [label, states it may be assigned to].
     *
     * The labels are English source strings; ar_EG.csv carries the wording
     * BUSINESS.md section 12 specifies. They are NOT stored as Arabic here,
     * because a status label lives in sales_order_status_label per store view
     * and the admin's own store view is English.
     *
     * The FIRST state in each list is the one the station most naturally sits
     * in; the rest are the states it must remain settable in. See the class
     * header for why each extra one is there.
     *
     * @var array<string, array{label: string, states: string[]}>
     */
    private const STATUSES = [
        self::AWAITING_APPROVAL => [
            'label' => 'Awaiting approval',
            'states' => self::FULFILMENT_STATES,
        ],
        self::PACKED => [
            'label' => 'Packed',
            'states' => self::FULFILMENT_STATES,
        ],
        self::OUT_FOR_DELIVERY => [
            'label' => 'Out for delivery',
            'states' => self::FULFILMENT_STATES,
        ],
        self::READY_FOR_PICKUP => [
            'label' => 'Ready for collection at the branch',
            'states' => self::FULFILMENT_STATES,
        ],
        self::DELIVERED => [
            'label' => 'Delivered',
            'states' => self::FULFILMENT_STATES,
        ],
    ];

    /**
     * @return array<string, array{label: string, states: string[]}>
     */
    public static function all(): array
    {
        return self::STATUSES;
    }

    public static function isSpartrakStatus(?string $status): bool
    {
        return $status !== null && isset(self::STATUSES[$status]);
    }

    /**
     * The states this station may stand in.
     *
     * @return string[]
     */
    public static function statesFor(?string $status): array
    {
        return self::STATUSES[$status]['states'] ?? [];
    }

    /**
     * May this station stand in this state?
     *
     * Read from the SAME table the setup patch assigns from, so the code's idea
     * of a legal pairing and the database's cannot drift — which is the whole
     * reason this list is here rather than in the patch.
     */
    public static function isAllowedInState(?string $status, ?string $state): bool
    {
        return $state !== null && in_array($state, self::statesFor($status), true);
    }
}
