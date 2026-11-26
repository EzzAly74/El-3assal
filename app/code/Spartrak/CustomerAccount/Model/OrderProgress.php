<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAccount\Model;

use Magento\Framework\Phrase;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;
use Spartrak\PickupLocation\Model\ConsignmentPolicy;
use Spartrak\PickupLocation\Model\DeliveryStatus;
use Spartrak\PickupLocation\Model\FulfilmentChannel;
use Spartrak\PickupLocation\Model\PickupType;

/**
 * The four-step delivery tracker Figma draws on the order page (562:19205 and
 * its status row 562:19211), expressed as data.
 *
 * ===========================================================================
 * THE STATIONS ARE ORDER STATUSES, WITH A STRUCTURAL FALLBACK
 * ===========================================================================
 * BUSINESS.md section 12 (`.claude/elassal-pickup-mawqef-feature.md`), §4, is
 * explicit that the admin CHANGES THE ORDER'S STATUS to
 * `شحنتك في الطريق اليك`, and that this act is the trigger which demands the
 * driver and vehicle details. So the stations are real statuses, created by
 * Spartrak_PickupLocation's AddDeliveryStatuses patch:
 *
 *     spartrak_awaiting_approval   بانتظار الموافقة        pending_payment, new
 *     spartrak_packed              تم التعبئة              processing
 *     spartrak_out_for_delivery    شحنتك في الطريق اليك    processing, complete
 *     spartrak_delivered           تم التوصيل              complete, processing
 *
 * A status alone is not enough, though. None of the four is a state's DEFAULT
 * status (see DeliveryStatus for why that would be dangerous), so a freshly
 * placed order carries core's `pending`, and an order that a merchant invoices
 * and ships the ordinary Magento way never passes through any of them.
 *
 * So there are two sources, and they are strictly RANKED — not interleaved,
 * which is how they were read at first and which produced a rail that lied:
 *
 *   1. a `spartrak_*` status, answered on its own. It is a deliberate human
 *      statement about where the goods are, which is exactly what this rail
 *      reports.
 *   2. failing that, structure: state complete/closed -> collected, a shipment
 *      exists -> in transit, state processing -> packed, otherwise awaiting.
 *
 * The ranking matters because the two now disagree BY DESIGN.
 * Spartrak_PickupLocation completes an order commercially the moment the goods
 * are collected, and an admin may raise the shipment at dispatch — either of
 * which puts an order in state `complete` while the parcel is still in a
 * vehicle. Reading the state first told that shopper `تم الاستلام`, that they
 * had collected an order still on its way to them.
 *
 * The structural fallback is still what stops the tracker sticking at station
 * one for a shop that has not adopted the Arabic status vocabulary — and
 * `hasShipments()` in particular is honest there, because a shipment on such an
 * order is created by the same action that hands the parcel over.
 *
 * ===========================================================================
 * CANCELLED IS NOT A STEP
 * ===========================================================================
 * A cancelled order has not reached station four, nor is it waiting at station
 * one — it has left the rail. Figma draws no cancelled variant, so rather than
 * inventing one the tracker reports `isOffRail()` and the template falls back
 * to the order's own status label. Same for `holded`, which is a pause a
 * shopper can do nothing about.
 */
class OrderProgress
{
    public const STEP_AWAITING_APPROVAL = 0;
    public const STEP_PACKED = 1;
    public const STEP_IN_TRANSIT = 2;
    public const STEP_DELIVERED = 3;

    /**
     * Figma's own wording, in Figma's own order (562:19212-19215).
     *
     * Written left-to-right as step 0..3; the RTL page renders them from the
     * reading start, which the stylesheet handles — the DATA has one order.
     *
     * THIS IS THE DELIVERY CHANNEL'S VOCABULARY. See CHANNEL_LABELS below.
     */
    private const LABELS = [
        // `في انتظار التأكيد`, not Figma's `بانتظار الموافقة`: client decision
        // at handoff, so the station agrees with the order success page, which
        // now tells the shopper the order is received and under review.
        self::STEP_AWAITING_APPROVAL => 'Awaiting confirmation',
        self::STEP_PACKED => 'Packed',
        self::STEP_IN_TRANSIT => 'Your shipment is on its way',
        self::STEP_DELIVERED => 'Delivered',
    ];

    /**
     * ===========================================================================
     * FOUR STATIONS, THREE VOCABULARIES
     * ===========================================================================
     * The rail above described a COURIER DELIVERY, and it was shown unchanged to
     * shoppers who had chosen neither. On the two pickup channels it was simply
     * untrue:
     *
     *   `شحنتك في الطريق اليك` — "your shipment is on its way to you" — told a
     *   branch-collection shopper that something was travelling towards them.
     *   Nothing was. The parcel was sitting on a shelf in a shop, waiting for
     *   them to walk in.
     *
     *   `تم التوصيل` — "delivered" — told a station-collection shopper that
     *   somebody had delivered their order. Nobody had; they collected it
     *   themselves from a transport yard.
     *
     * A tracking rail that misdescribes the thing it tracks is worse than no
     * rail, because it is believed. So stations 2 and 3 take the words of the
     * channel the shopper actually chose:
     *
     *   station          delivery                  branch                 depot
     *   ---------------  ------------------------  ---------------------  ---------------------
     *   0 awaiting       في انتظار التأكيد         في انتظار التأكيد      في انتظار التأكيد
     *   1 packed         تم التعبئة                تم التعبئة             تم التعبئة
     *   2 in transit     شحنتك في الطريق اليك      جاهز للاستلام من الفرع  الشحنة مع السائق
     *   3 done           تم التوصيل                تم الاستلام            تم الاستلام
     *
     * STATIONS 0 AND 1 ARE GENUINELY SHARED, and are deliberately not
     * duplicated: "we have your order" and "it is packed" mean the same thing
     * however it leaves the building.
     *
     * NO NEW ORDER STATUSES. This changes what the four stations are CALLED, not
     * what they are — the same `spartrak_*` statuses drive them, the same
     * structural fallbacks apply, and there is nothing to configure or migrate.
     * Figma draws four stations (562:19205) and there are still four.
     *
     * @var array<string, array<int, string>>
     */
    private const CHANNEL_LABELS = [
        PickupType::BRANCH => [
            self::STEP_IN_TRANSIT => 'Ready for collection at the branch',
            self::STEP_DELIVERED => 'Collected',
        ],
        PickupType::DEPOT => [
            // Not "on its way to you": on this channel the parcel is with a
            // named driver heading for a station the shopper travels to. The
            // driver is the fact that matters, and it is what the card below
            // the rail is about.
            self::STEP_IN_TRANSIT => 'Your order is with the driver',
            self::STEP_DELIVERED => 'Collected',
        ],
    ];

    /**
     * ===========================================================================
     * THE REASSURANCE BAND SAYS THE SAME THING THE RAIL DOES
     * ===========================================================================
     * The band above the tracker (562:19702) announces the dispatch in a
     * sentence, where the rail announces it in a station label. They are the
     * same fact, so they are built from the same table.
     *
     * REPORTED DEFECT: a branch-collection order read
     * `لقد تم شحن الطلب الخاص بك` — "your order has been shipped" — while the
     * rail directly beneath it read `جاهز للاستلام من الفرع`. Nothing had been
     * shipped to that customer; the parcel was on a shelf in a shop waiting for
     * them to walk in. The heading had only two forms, `موقف` and everything
     * else, so branch collection fell through to the courier wording.
     *
     * The band is now channel-aware exactly as CHANNEL_LABELS is, and for the
     * same reason: a page that describes one event two ways is believed twice.
     *
     * @var array<string, string>
     */
    private const DISPATCH_HEADINGS = [
        PickupType::BRANCH => 'Your order is ready for collection at the branch',
        // The driver is the fact that matters on this channel, and the card
        // directly below the band is about him.
        PickupType::DEPOT => 'Your order is with the driver now',
    ];

    public function __construct(
        private readonly FulfilmentChannel $channel,
        // Which `موقف` networks carry with a named driver — see getLabels().
        private readonly ConsignmentPolicy $consignmentPolicy
    ) {
    }

    /**
     * Which station the order is standing at, or null when it is off the rail.
     */
    public function getStep(OrderInterface $order): ?int
    {
        if ($this->isOffRail($order)) {
            return null;
        }

        $status = (string) $order->getStatus();

        /**
         * ===================================================================
         * THE EXPLICIT STATION OUTRANKS EVERY STRUCTURAL FACT
         * ===================================================================
         * This used to interleave the two — status OR state on each line — and
         * that reads as equivalent when it is not. `state === complete` won
         * over `status === spartrak_out_for_delivery`, because it was tested
         * first, and the two now genuinely disagree by design:
         * Spartrak_PickupLocation completes an order commercially the moment
         * the goods are collected, and an admin may raise the shipment at
         * dispatch, either of which puts an order in `complete` while the
         * parcel is still in a vehicle.
         *
         * The shopper was then told `تم الاستلام` — you collected this — about
         * an order still on its way to them. A rail that misdescribes the
         * thing it tracks is worse than no rail, because it is believed.
         *
         * So a `spartrak_*` status is answered on its own, first. It is a
         * deliberate human statement about where the goods are, which is
         * exactly what the rail reports; the structure below is only consulted
         * for an order that carries no such statement at all.
         */
        if (DeliveryStatus::isSpartrakStatus($status)) {
            return match ($status) {
                DeliveryStatus::DELIVERED => self::STEP_DELIVERED,
                // Two statuses, one station. `spartrak_ready_for_pickup` is the
                // BRANCH channel's form of "it has left us and is waiting for
                // you" — a parcel on a shelf rather than in a vehicle — and the
                // rail draws the same third dot for both. See
                // Spartrak\PickupLocation\Model\DeliveryStatus for why the
                // business needs them to be two statuses even though the
                // shopper sees one station.
                // READY_AT_STATION is the self-collect `موقف` form of the same
                // station — see Spartrak\PickupLocation\Model\ChannelStatusPolicy.
                DeliveryStatus::OUT_FOR_DELIVERY,
                DeliveryStatus::READY_FOR_PICKUP,
                DeliveryStatus::READY_AT_STATION => self::STEP_IN_TRANSIT,
                DeliveryStatus::PACKED => self::STEP_PACKED,
                default => self::STEP_AWAITING_APPROVAL,
            };
        }

        /**
         * Processing is core's `processing` status, step two of the business's
         * workflow (DeliveryStatus), and an admin can now set it while the
         * order is still in state `new` — a cash order approved before it is
         * invoiced. The structural fallback below reads that state as station
         * zero, so the explicit status is answered here, as the Spartrak ones
         * are above. Its label is getLabels()'s business.
         */
        if ($status === DeliveryStatus::PROCESSING) {
            return self::STEP_PACKED;
        }

        /**
         * ===================================================================
         * THE STRUCTURAL FALLBACK, for an order that never entered the Arabic
         * vocabulary — one invoiced and shipped the ordinary Magento way, or
         * built by an integration.
         * ===================================================================
         */
        $state = (string) $order->getState();

        if ($state === Order::STATE_COMPLETE || $state === Order::STATE_CLOSED) {
            return self::STEP_DELIVERED;
        }

        // Asked before the packed test: an order can carry a shipment while its
        // state is still `processing`, and the parcel being in a vehicle is the
        // more specific fact.
        if ($order instanceof Order && $order->hasShipments()) {
            return self::STEP_IN_TRANSIT;
        }

        if ($state === Order::STATE_PROCESSING) {
            return self::STEP_PACKED;
        }

        return self::STEP_AWAITING_APPROVAL;
    }

    /**
     * Cancelled and on-hold orders, which the rail cannot describe.
     */
    public function isOffRail(OrderInterface $order): bool
    {
        return in_array(
            (string) $order->getState(),
            [Order::STATE_CANCELED, Order::STATE_HOLDED],
            true
        );
    }

    /**
     * The four station labels, in the vocabulary of THIS order's channel.
     *
     * Takes the order, where it used to take nothing. A label list that does not
     * know which order it is labelling can only describe one channel, and it
     * described the wrong one two times out of three — see CHANNEL_LABELS.
     *
     * @return array<int, Phrase>
     */
    public function getLabels(?OrderInterface $order = null): array
    {
        $overrides = self::CHANNEL_LABELS[$this->channel->get($order)] ?? [];

        /**
         * ===================================================================
         * A `موقف` WITH NO DRIVER DOES NOT SAY "WITH THE DRIVER"
         * ===================================================================
         * `استلام من الموقف` is one carrier over several transport networks,
         * and only some of them hand the parcel to a named driver the shopper
         * meets at the station — which is the fact
         * `الشحنة مع السائق` reports, and the fact the driver card beside it
         * is about. On the others the parcel simply waits at the station to be
         * collected, exactly as it waits at a branch: there is no driver, no
         * card, and no number to ring.
         *
         * Model\ConsignmentPolicy is the one authority on which is which —
         * shared with the card, the admin panel and the dispatch gate — so a
         * shopper cannot be told about a driver on a page that shows none.
         *
         * `Ready for collection` rather than the branch's own
         * `Ready for collection at the branch`: the place is a public
         * transport station and calling it a branch would be a different
         * untruth. FLAGGED as the one string here with no frame behind it —
         * Figma draws the delivery rail (562:19205) and the design has no
         * variant for a driverless station — so it is the branch line with the
         * place removed rather than new copy, and it is worth a designer's
         * confirmation.
         */
        if ($this->consignmentPolicy->isSelfCollectDepot($order)) {
            $overrides[self::STEP_IN_TRANSIT] = 'Ready for collection';
        }

        /**
         * Station one is shared by two workflow steps: Processing and Ready
         * for Shipment (`spartrak_packed`). Figma's `تم التعبئة` is true of the
         * second only, so while the order is still Processing the station says
         * so — the same no-lying rule as the channel labels above. Once it
         * moves on, the station reads Figma's wording again.
         */
        if ($order !== null && (string) $order->getStatus() === DeliveryStatus::PROCESSING) {
            $overrides[self::STEP_PACKED] = 'Processing';
        }

        $labels = [];

        foreach (self::LABELS as $step => $label) {
            $labels[$step] = __($overrides[$step] ?? $label);
        }

        return $labels;
    }

    /**
     * The station the shopper is at, phrased for the "حالة التوصيل الحالية"
     * line in the order-details panel (562:19520).
     *
     * The STATION's label, not the order's status label. The two agree when the
     * admin uses the Arabic vocabulary and diverge when they do not — and the
     * panel sits directly beside the rail, so it has to say the same thing the
     * rail is showing or the page contradicts itself. (§8 of the spec records
     * exactly that contradiction as a bug in the built mock.)
     *
     * Off the rail, the order's own status label is the only true thing to say.
     */
    public function getCurrentLabel(OrderInterface $order): Phrase
    {
        $step = $this->getStep($order);

        if ($step === null) {
            return __((string) ($order instanceof Order ? $order->getStatusLabel() : $order->getStatus()));
        }

        // Through getLabels() rather than off LABELS directly, so this line and
        // the rail beside it cannot describe the channel differently.
        return $this->getLabels($order)[$step];
    }

    /**
     * The reassurance band's heading — the dispatch, phrased for THIS order's
     * channel.
     *
     * See DISPATCH_HEADINGS. It lives here rather than on
     * PickupLocation\ViewModel\OrderConsignment, where it began, because that
     * class can only answer "is there a driver card" — which made branch
     * collection indistinguishable from courier delivery, and it was the branch
     * that got the wrong sentence.
     */
    public function getDispatchHeading(OrderInterface $order): Phrase
    {
        $channel = $this->channel->get($order);

        /**
         * A `موقف` WITH NO DRIVER IS NOT "WITH THE DRIVER" — the same
         * distinction getLabels() draws at station two, drawn from the same
         * authority so the band and the station cannot disagree. On these
         * networks nobody is carrying the parcel: it waits at the station to be
         * collected, exactly as it waits at a branch.
         */
        if ($this->consignmentPolicy->isSelfCollectDepot($order)) {
            return __('Your order is ready for collection');
        }

        return __(self::DISPATCH_HEADINGS[$channel] ?? 'Your order has been shipped');
    }

    /**
     * How far along the rail the filled portion runs, 0..1.
     *
     * Returned as a ratio rather than a percentage string so the stylesheet
     * owns the unit — and so the four-station geometry lives in CSS, where the
     * rail's padding and dot size already are.
     */
    public function getCompletion(OrderInterface $order): float
    {
        $step = $this->getStep($order);

        if ($step === null) {
            return 0.0;
        }

        return $step / (count(self::LABELS) - 1);
    }

    /**
     * Has the shipment left the building?
     *
     * Asked by the order page to decide whether the dispatch band and the
     * `موقف` card belong on screen — §6's visibility table in one method, so
     * the template does not compare step numbers itself.
     */
    public function isDispatched(OrderInterface $order): bool
    {
        $step = $this->getStep($order);

        return $step === self::STEP_IN_TRANSIT || $step === self::STEP_DELIVERED;
    }
}
