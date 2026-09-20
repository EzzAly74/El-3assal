<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use Spartrak\Payment\Model\PaymentTiming;
use Spartrak\PickupLocation\Model\DeliveryStatus;

/**
 * PAYMENT ACCEPTED MOVES THE ORDER TO `تم التعبئة`.
 *
 * ===========================================================================
 * THE TRANSITION §2 SPECIFIES, AND WHICH NOTHING IMPLEMENTED
 * ===========================================================================
 * The spec's transition table is explicit:
 *
 *   | station 0 -> station 1 | **payment accepted**: an offline invoice is
 *   | raised (InstaPay approval, or an admin invoicing COD)
 *   | human decision, AUTOMATIC TRANSITION |
 *
 * and §10 lists the consequence of it not being wired as a corrected defect:
 *
 *   > **Approving payment did not move the order**, so both the admin and the
 *   > customer's rail showed "pending" on an invoiced order.
 *
 * Only half of that was actually corrected. The customer's rail stopped lying
 * because Model\OrderProgress falls back to `state === processing` for station
 * one — but the ORDER ITSELF never moved: the admin's own status field still
 * read "Processing" beside fully invoiced items, and no `spartrak_*` status was
 * ever set until somebody chose one by hand. The rail was right by accident.
 *
 * ===========================================================================
 * `sales_order_invoice_register`, AND WHY THAT EXACT EVENT
 * ===========================================================================
 * It is dispatched inside `Invoice::register()`, with the order in the payload
 * and BEFORE the order is saved. So the status set here rides the same save the
 * invoice does — one write, one history entry, no second transaction that
 * could fail on its own and leave the two out of step.
 *
 * `sales_order_invoice_pay` was the alternative and is narrower than the rule:
 * an offline invoice on this store is raised and paid in one action, but a
 * capture-later payment method registers without paying, and the goods are
 * packed either way once the invoice exists.
 *
 * Magento's own state handler will move the order from `new` to `processing`
 * during the same save and stamp `processing`'s default status over this one —
 * which is what Plugin\Sales\KeepFulfilmentStage exists to undo.
 *
 * ===========================================================================
 * IT NEVER MOVES AN ORDER BACKWARDS
 * ===========================================================================
 * A second invoice on a partially-invoiced order, or an admin invoicing
 * something that is already out with a driver, must not reset the rail to
 * "packed". So the stamp applies only to an order that has not yet reached a
 * later station — and any status that is NOT one of this module's four is
 * treated as station zero, because that is what it is: an order still carrying
 * core's `pending` has not started moving.
 *
 * ===========================================================================
 * AND IT DOES NOT APPLY AT ALL WHEN THE MONEY IS COLLECTED AT THE HANDOVER
 * ===========================================================================
 * This whole observer implements one sentence — "payment accepted moves the
 * order to `تم التعبئة`" — and that sentence is only true when the payment
 * comes BEFORE the goods move.
 *
 * On a method paid at the handover the invoice means the opposite thing: it is
 * raised when the driver has collected the cash, which is at or after the last
 * station. Stamping `تم التعبئة` on that event would answer "the parcel has
 * just been packed" to the news that the customer has paid for it in their own
 * hands — the rail moving backwards at the one moment it should be finishing.
 * The guard above already catches an order sitting at a later STATION, but it
 * cannot catch one whose status nobody ever moved, which is exactly the case a
 * cash order arrives in.
 *
 * Those orders reach `تم التعبئة` the way they always did: somebody packs them
 * and says so. There is no automatic transition to invent, because for them
 * station 0 is not "waiting for the money" — it is the merchant confirming the
 * order, which is a human act with no event behind it.
 *
 * Which methods these are is admin configuration and nothing here names one;
 * see Spartrak\Payment\Model\PaymentTiming.
 */
class StampPackedOnPaymentApproval implements ObserverInterface
{
    /**
     * The stations that are already at or beyond `تم التعبئة`.
     */
    private const AT_OR_BEYOND_PACKED = [
        DeliveryStatus::PACKED,
        DeliveryStatus::OUT_FOR_DELIVERY,
        // The branch channel's form of OUT_FOR_DELIVERY, and at the same
        // station. Without it here, invoicing an order whose parcel is already
        // waiting on a branch shelf would reset the rail to `تم التعبئة` and
        // tell the shopper to stop coming.
        DeliveryStatus::READY_FOR_PICKUP,
        DeliveryStatus::DELIVERED,
    ];

    public function __construct(
        // Not in this module's <sequence> and deliberately so — see the note on
        // Model\PaymentApproval's constructor for the cycle that would create.
        private readonly PaymentTiming $paymentTiming
    ) {
    }

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getData('order');

        if (!$order instanceof Order) {
            return;
        }

        // See the class header: on these orders an invoice records money taken
        // at the handover, which is the end of the journey and not the start.
        if ($this->paymentTiming->isDueOnHandover($order)) {
            return;
        }

        /**
         * An order that is being cancelled, held or refunded is not being
         * packed. `canUnhold()` is Magento's own "is it on hold" test.
         */
        if ($order->isCanceled() || $order->canUnhold()) {
            return;
        }

        if (in_array((string) $order->getStatus(), self::AT_OR_BEYOND_PACKED, true)) {
            return;
        }

        if (!DeliveryStatus::isAllowedInState(DeliveryStatus::PACKED, Order::STATE_PROCESSING)) {
            // Defensive: the station's own definition says where it may stand,
            // and if somebody narrows it this observer must not force it.
            return;
        }

        $order->setStatus(DeliveryStatus::PACKED);
    }
}
