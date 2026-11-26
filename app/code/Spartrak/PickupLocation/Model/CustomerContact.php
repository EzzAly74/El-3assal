<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Model;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\AddressInterface;

/**
 * Fills the contact half of a pickup order's address — shipping AND billing —
 * from the signed-in customer's account.
 *
 * ===========================================================================
 * WHY THIS IS NEEDED, AND WHY IT IS A FALLBACK AND NOT AN OVERWRITE
 * ===========================================================================
 * A pickup address is synthesised from the chosen branch or depot, which
 * supplies the geography but not the person. A shopper with an EMPTY ADDRESS
 * BOOK sends no name or phone with it (Magento_Checkout's
 * checkout-data-resolver falls back to a new-customer-address carrying nothing
 * but the default country), and neither does the billing address the browser
 * submits at place-order.
 *
 * saveAddressInformation() does not notice: it validates only that a country
 * is set. Place-order does — Magento\Quote\Model\ValidationRules\
 * ShippingAddressValidationRule and BillingAddressValidationRule run
 * Quote\Address::validate(), which requires a first name, a last name and a
 * telephone. So the shopper reached the payment step and was stopped at the
 * very end — after, on a bank transfer, possibly having paid.
 *
 * The details come from the customer's own account: name from the account,
 * telephone from `phone_number` — the OTP-verified number that IS their
 * identity on this storefront (a Google sign-up adds it before checkout, see
 * Spartrak_Checkout's ViewModel\PhoneRequirement). Nothing is fabricated, and
 * nothing is asked for twice.
 *
 * ONLY EMPTY FIELDS ARE FILLED. A shopper who chose an address keeps the
 * contact details they chose for this order, including a different telephone;
 * the account is the fallback, never the authority. A GUEST is unaffected:
 * there is no account to read, and guest checkout collects its own.
 */
class CustomerContact
{
    /**
     * The customer's own phone, their login identity rather than an address
     * field — see Spartrak_CustomerAuth's AddPhoneAttributes patch. Named
     * locally, the way every other consumer of this attribute names it.
     */
    private const CUSTOMER_PHONE_ATTRIBUTE = 'phone_number';

    public function __construct(
        private readonly CartRepositoryInterface $cartRepository
    ) {
    }

    public function fillFromAccount(AddressInterface $address, int $cartId): void
    {
        $customer = $this->customer($cartId);

        if ($customer === null) {
            return;
        }

        if ($this->isBlank($address->getFirstname())) {
            $address->setFirstname($customer->getFirstname());
        }

        if ($this->isBlank($address->getLastname())) {
            $address->setLastname($customer->getLastname());
        }

        if ($this->isBlank($address->getEmail())) {
            $address->setEmail($customer->getEmail());
        }

        if ($this->isBlank($address->getTelephone())) {
            $phone = $customer->getCustomAttribute(self::CUSTOMER_PHONE_ATTRIBUTE);

            if ($phone !== null && !$this->isBlank((string) $phone->getValue())) {
                $address->setTelephone((string) $phone->getValue());
            }
        }
    }

    /**
     * The quote's own customer, or null for a guest.
     *
     * Read off the QUOTE rather than the session: the checkout plugins are
     * registered globally, so they also run for the REST endpoints, where there
     * is no frontend session to ask. The repository caches by id, so the load
     * core is about to do itself is not repeated.
     */
    private function customer(int $cartId): ?CustomerInterface
    {
        try {
            $quote = $this->cartRepository->getActive($cartId);
        } catch (NoSuchEntityException) {
            // The cart is gone or not active. Core's own getActive() is the
            // very next thing to run and reports it properly.
            return null;
        }

        return $quote->getCustomerId() ? $quote->getCustomer() : null;
    }

    private function isBlank(?string $value): bool
    {
        return trim((string) $value) === '';
    }
}
