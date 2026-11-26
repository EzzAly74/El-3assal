<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Plugin\Checkout;

use Magento\Checkout\Model\PaymentInformationManagement;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Api\Data\PaymentInterface;
use Spartrak\PickupLocation\Model\CustomerContact;
use Spartrak\PickupLocation\Model\PickupType;
use Spartrak\PickupLocation\Model\PlaceholderAddress;

/**
 * Stops the browser's empty billing address overwriting the one a pickup order
 * already has.
 *
 * ===========================================================================
 * THE DEFECT THIS EXISTS FOR
 * ===========================================================================
 * A shopper with an empty address book who collects from a branch or a depot
 * reached the payment step and was then refused at place-order with
 *
 *     Please check the billing address information. "firstname" is required.
 *     "lastname" ... "street" ... "city" ... "telephone" ... "regionId" ...
 *
 * — POST /V1/carts/mine/payment-information, 400.
 *
 * ApplyPickupLocation gives such a quote a real billing address at the SHIPPING
 * step, copied from the chosen location (which is Magento's own "billing
 * defaults to shipping" rule, run at the point where it can produce something
 * valid). That part works. What undid it is what the browser sends next:
 *
 *     Magento_Checkout/js/action/place-order.js
 *         payload = {
 *             cartId: quote.getQuoteId(),
 *             billingAddress: quote.billingAddress(),   <-- still the empty one
 *             paymentMethod: paymentData
 *         };
 *
 * `quote.billingAddress()` is the placeholder the CLIENT set before the server
 * had synthesised anything, and nothing on the client ever refreshes it. Core
 * then does exactly as it is told:
 *
 *     if ($billingAddress) {
 *         $quote->removeAddress($quote->getBillingAddress()->getId());
 *         $quote->setBillingAddress($billingAddress);
 *     }
 *
 * so the good address is deleted and the empty one takes its place, a moment
 * before BillingAddressValidationRule reads it.
 *
 * ===========================================================================
 * WHAT THIS PLUGIN DOES — AND DELIBERATELY DOES NOT DO
 * ===========================================================================
 * It declines the placeholder, by passing null in its place. Core's `if
 * ($billingAddress)` is then false, the existing billing address is left where
 * it is, and the order is placed against the address the server built.
 *
 * It does NOT rebuild the address. That would be the pickup synthesis written a
 * second time, in a second class, to be kept in step by hand — the thing
 * CLAUDE.md section 9 rules out. The only question asked here is "is this worth
 * keeping", and even that is not answered locally: PlaceholderAddress owns it,
 * shared with ApplyPickupLocation so the two cannot disagree about what an
 * empty address looks like.
 *
 * SCOPED TO PICKUP QUOTES. A delivery order that somehow posts an empty billing
 * address is a different problem with a different right answer, and core's
 * message for it is accurate. This only intervenes where the quote's shipping
 * address carries a pickup location, i.e. where we know the billing address on
 * the quote was completed by us and is worth more than the one being posted.
 *
 * ===========================================================================
 * WHY BOTH METHODS ARE PLUGGED
 * ===========================================================================
 * `savePaymentInformationAndPlaceOrder()` is what POST
 * /V1/carts/mine/payment-information resolves to (Magento_Checkout's
 * webapi.xml), and it calls `savePaymentInformation()` on `$this` — an internal
 * call, which plugins never intercept. Core is aware of this and says so in a
 * comment of its own beside that line. So plugging only the inner method would
 * have had no effect at all on the request that fails, and plugging only the
 * outer one would miss the payment methods that call `set-payment-information`
 * first. Both, through one private method.
 */
class KeepPickupBillingAddress
{
    public function __construct(
        private readonly CartRepositoryInterface $cartRepository,
        private readonly PlaceholderAddress $placeholderAddress,
        private readonly CustomerContact $customerContact
    ) {
    }

    /**
     * @param PaymentInformationManagement $subject
     * @param int $cartId
     * @param PaymentInterface $paymentMethod
     * @param AddressInterface|null $billingAddress
     * @return array{0: int, 1: PaymentInterface, 2: AddressInterface|null}
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeSavePaymentInformationAndPlaceOrder(
        PaymentInformationManagement $subject,
        $cartId,
        PaymentInterface $paymentMethod,
        ?AddressInterface $billingAddress = null
    ): array {
        return [$cartId, $paymentMethod, $this->keepBetterAddress((int) $cartId, $billingAddress)];
    }

    /**
     * @param PaymentInformationManagement $subject
     * @param int $cartId
     * @param PaymentInterface $paymentMethod
     * @param AddressInterface|null $billingAddress
     * @return array{0: int, 1: PaymentInterface, 2: AddressInterface|null}
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeSavePaymentInformation(
        PaymentInformationManagement $subject,
        $cartId,
        PaymentInterface $paymentMethod,
        ?AddressInterface $billingAddress = null
    ): array {
        return [$cartId, $paymentMethod, $this->keepBetterAddress((int) $cartId, $billingAddress)];
    }

    /**
     * Returns the address core should use: the one it was given, or null to
     * mean "keep the one already on the quote".
     */
    private function keepBetterAddress(int $cartId, ?AddressInterface $billingAddress): ?AddressInterface
    {
        if ($billingAddress === null || !$this->isPickupQuote($cartId)) {
            return $billingAddress;
        }

        if ($this->placeholderAddress->isPlaceholder($billingAddress)) {
            return null;
        }

        // A real address the browser chose is kept — but the contact half it
        // may lack (a Google account's address has no telephone) is filled
        // from the account, exactly as the shipping step fills the pickup
        // address, so BillingAddressValidationRule does not refuse the order
        // at the very last step.
        $this->customerContact->fillFromAccount($billingAddress, $cartId);

        return $billingAddress;
    }

    /**
     * Whether this quote's shipping address is a pickup location.
     *
     * Read off the saved quote, not off the request: by this point the shipping
     * step has run and stamped `spartrak_pickup_id` on the address (see
     * ApplyPickupLocation and the quote_address columns in db_schema.xml), so
     * this is the order's own record of what it is rather than a claim the
     * caller makes about it.
     */
    private function isPickupQuote(int $cartId): bool
    {
        try {
            $quote = $this->cartRepository->getActive($cartId);
        } catch (NoSuchEntityException) {
            // Not this plugin's error to report; core is about to load the same
            // cart and say so properly.
            return false;
        }

        $shippingAddress = $quote->getShippingAddress();

        // The pickup TYPE, not a positive id: a depot the shopper added
        // themselves (Model\CustomDepot) is a pickup with no id at all, and
        // must keep its billing address exactly as a listed one does.
        // ApplyPickupLocation clears the type for a delivery, so it is set
        // only while the shipping address really is a pickup point.
        return $shippingAddress !== null
            && PickupType::isValid((string) $shippingAddress->getData('spartrak_pickup_type'));
    }
}
