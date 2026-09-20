<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Payment\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * WHEN IS THE MONEY DUE — BEFORE THE GOODS LEAVE, OR WHEN THE CUSTOMER TAKES
 * THEM?
 *
 * ===========================================================================
 * THE REPORTED DEFECT: "ON NON-INSTAPAY PAYMENTS THERE IS NO APPROVED STATUS"
 * ===========================================================================
 * The `موقف` consignment panel refuses to let a dispatcher record the driver
 * and vehicle until the payment has been accepted, and it decided that by
 * asking whether an invoice exists. That is exactly right for a method the
 * customer pays with BEFORE the parcel moves — a manual InstaPay transfer is
 * approved by a human, and approving it raises the invoice.
 *
 * It is wrong, and unworkable, for a method the customer pays with at the
 * handover. There is no approval event on such an order and never will be: the
 * money arrives when the driver hands the parcel over. The panel therefore sat
 * on a yellow "Waiting for payment approval" band for the whole life of the
 * order, and the only instruction it offered — invoice it — asks a merchant to
 * record money they have not received, to unlock a form, on an order that is
 * still in the warehouse.
 *
 * ===========================================================================
 * IT IS A FACT ABOUT THE PAYMENT METHOD, AND THE MERCHANT OWNS IT
 * ===========================================================================
 * NOTHING IN THIS CODEBASE NAMES A PAYMENT METHOD. There is no test for
 * `cashondelivery`, no constant, no class check — a store may take cash through
 * Magento's own offline method, through an acquirer's COD product, or through
 * something nobody has written yet, and all three have to work.
 *
 * So it is one multiselect, at
 * **Stores > Configuration > Sales > Checkout > Payment Timing**, listing the
 * methods whose money arrives at the handover. Everything not on that list is
 * treated as paid before dispatch, which is the safe answer: it is the rule
 * that was already in force, so a merchant who never opens the page sees no
 * change and no order ships on an unrecorded payment by accident.
 *
 * ===========================================================================
 * WHY THE SETTING IS NOT ON THE PAYMENT METHOD'S OWN GROUP
 * ===========================================================================
 * The same reason Model\PresentationCatalog's rows are not: Stores >
 * Configuration > Sales > Payment Methods is generated from the installed
 * payment modules, one group per method, each owned by that method's module.
 * There is no supported way to add a field to a group a third party will create
 * later — which is what any future acquirer's COD product would be. One list
 * that names methods is reachable for all of them; a field per method is
 * reachable only for the ones we happen to ship.
 *
 * ===========================================================================
 * WHAT THIS DOES NOT DECIDE
 * ===========================================================================
 * It does not decide whether an order has been paid. `total_paid`, the invoice
 * and the order's own state answer that, and they keep answering it. This
 * answers the narrower question the fulfilment flow actually asks: is a payment
 * record something we are entitled to WAIT FOR before we let the goods go.
 */
class PaymentTiming
{
    /**
     * Comma-separated payment method codes — the admin multiselect's own
     * storage format, which is why this is split rather than deserialized.
     */
    public const XML_PATH_COLLECTED_ON_HANDOVER = 'checkout/spartrak_payment_timing/collected_on_handover';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * True when this order's money is collected at the handover, so there is no
     * payment approval to wait for before dispatching it.
     *
     * False for an order with no payment record at all. That is not a judgement
     * about the order — it is the safe answer for a fact we cannot establish,
     * and it leaves the pre-existing "wait for the invoice" rule in force.
     */
    public function isDueOnHandover(?OrderInterface $order): bool
    {
        if ($order === null) {
            return false;
        }

        $payment = $order->getPayment();

        if ($payment === null) {
            return false;
        }

        return $this->isMethodDueOnHandover((string) $payment->getMethod(), $order->getStoreId());
    }

    /**
     * The same question about a method code, for callers with no order in hand
     * — the checkout, which knows only what the shopper has selected.
     *
     * @param int|string|null $store
     */
    public function isMethodDueOnHandover(string $methodCode, $store = null): bool
    {
        $methodCode = trim($methodCode);

        if ($methodCode === '') {
            return false;
        }

        return in_array($methodCode, $this->getMethodsDueOnHandover($store), true);
    }

    /**
     * @param int|string|null $store
     * @return string[]
     */
    public function getMethodsDueOnHandover($store = null): array
    {
        $configured = (string) $this->scopeConfig->getValue(
            self::XML_PATH_COLLECTED_ON_HANDOVER,
            ScopeInterface::SCOPE_STORE,
            $store
        );

        if (trim($configured) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $configured))));
    }
}
