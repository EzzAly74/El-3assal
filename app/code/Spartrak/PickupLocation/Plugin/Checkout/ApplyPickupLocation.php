<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Plugin\Checkout;

use Magento\Checkout\Api\Data\ShippingInformationInterface;
use Magento\Checkout\Model\ShippingInformationManagement;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Store\Model\ScopeInterface;
use Spartrak\PickupLocation\Model\LocationCatalog;
use Spartrak\PickupLocation\Model\PickupType;
use Spartrak\PickupLocation\Model\PlaceholderAddress;

/**
 * Turns "I will collect it from Branch 3" into a real shipping address.
 *
 * ===========================================================================
 * WHY THE ADDRESS HAS TO BE SYNTHESISED
 * ===========================================================================
 * Figma's branch frame (554:13119) and depot frame (554:13750) replace the
 * address list with a location list. There is no address form, no address
 * card, and nothing for a shopper to pick - inspected, not assumed: the branch
 * frame's "Shipping address container" (554:13280) contains two "Address item"
 * rows whose content is a branch NAME and a branch ADDRESS, and no form fields
 * anywhere in the subtree.
 *
 * But an order still needs somewhere to go. Magento validates the shipping
 * address before it will accept a shipping method, the fulfilment team prints
 * it, and the shipment record is addressed with it. So the chosen location IS
 * the shipping address for a pickup order, and this plugin writes it as one.
 * That is the same thing Magento's own in-store-pickup module does, for the
 * same reason.
 *
 * ===========================================================================
 * WHY `before`
 * ===========================================================================
 * Core's saveAddressInformation() validates the address and only then hands it
 * to the quote. A `before` plugin is therefore the ONLY position where the
 * synthesised fields are in place in time to pass that validation - an `after`
 * plugin would run once the address had already been rejected, and an `around`
 * would put this class in the path of a method it has no business intercepting.
 *
 * ===========================================================================
 * WHAT IT DOES NOT DO
 * ===========================================================================
 * It does not touch the customer's own address book. A pickup order leaves no
 * trace on the shopper's saved addresses, because they did not enter one.
 */
class ApplyPickupLocation
{
    /**
     * Where the customer's own contact details are kept when we overwrite the
     * geography. A pickup order still needs a person to hand the parcel to.
     */
    private const PRESERVED_FIELDS = ['firstname', 'lastname', 'telephone', 'email', 'company'];

    /**
     * The customer's own phone, which on this storefront is their login
     * identity rather than an address field — see Spartrak_CustomerAuth's
     * AddPhoneAttributes patch. Named locally, the way every other consumer of
     * this attribute in the codebase names it.
     */
    private const CUSTOMER_PHONE_ATTRIBUTE = 'phone_number';

    public function __construct(
        private readonly LocationCatalog $locationCatalog,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly PlaceholderAddress $placeholderAddress
    ) {
    }

    /**
     * @param ShippingInformationManagement $subject
     * @param int $cartId
     * @param ShippingInformationInterface $addressInformation
     * @return array{0: int, 1: ShippingInformationInterface}
     * @throws LocalizedException
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeSaveAddressInformation(
        ShippingInformationManagement $subject,
        $cartId,
        ShippingInformationInterface $addressInformation
    ): array {
        $address = $addressInformation->getShippingAddress();

        if ($address === null) {
            return [$cartId, $addressInformation];
        }

        $type = PickupType::fromCarrierCode($addressInformation->getShippingCarrierCode());

        if ($type === null) {
            // Delivery, not pickup. Clear any location left behind by an
            // earlier pass through the pickup segment, so an order that ends
            // up being delivered never carries a stale branch id.
            $this->clear($address);

            return [$cartId, $addressInformation];
        }

        $location = $this->resolveLocation($type, $addressInformation);

        $this->apply($address, $type, $location);
        $this->fillContactFromCustomer($address, (int) $cartId);
        $this->fillBillingFromPickup($addressInformation, $location, (int) $cartId);

        return [$cartId, $addressInformation];
    }

    /**
     * Gives a pickup order a billing address when the shopper supplied none.
     *
     * ===========================================================================
     * THIS IS CORE'S OWN RULE, RUN AT THE ONLY POINT WHERE IT CAN WORK
     * ===========================================================================
     * Magento_Checkout/js/model/shipping-save-processor/default.js opens with:
     *
     *     if (!quote.billingAddress() && quote.shippingAddress().canUseForBilling()) {
     *         selectBillingAddressAction(quote.shippingAddress());
     *     }
     *
     * "Billing defaults to shipping" is therefore already Magento's policy, not
     * something invented here. The problem is WHEN it runs: in the browser,
     * before this plugin has turned the chosen branch or depot into an address.
     * For a shopper with an empty address book the thing it copies is Magento's
     * placeholder quote address — a default country and nothing else — and
     * ShippingInformationManagement then saves that placeholder onto the quote
     * as the billing address.
     *
     * saveAddressInformation() does not object; it validates only the SHIPPING
     * address, and only that it has a country. Place-order does:
     * Magento\Quote\Model\ValidationRules\BillingAddressValidationRule runs
     * Quote\Address::validate() over the billing address and answers
     *
     *     Please check the billing address information. "firstname" is required.
     *     "lastname" ... "street" ... "city" ... "telephone" ... "regionId" ...
     *
     * which is the reported defect, and the last wall between a pickup shopper
     * and their order.
     *
     * So the copy is redone here, once the shipping address is real. Same rule,
     * same data, three lines later in the request.
     *
     * ONLY WHEN THE BILLING ADDRESS IS A PLACEHOLDER. A shopper who picked a
     * billing address from their book, or whose payment method collected one,
     * has said something about where they are billed and that answer is kept —
     * `isPlaceholder()` asks whether there is a street and a city, which is what
     * separates an address a person supplied from the empty object core builds
     * when there is nothing to supply.
     *
     * NO PICKUP MARKERS ON IT. The billing address gets the location's postal
     * fields and the customer's contact details, and NOT `spartrak_pickup_*`.
     * Those say "this parcel is collected from here", which is a fact about the
     * shipment; stamping them on the billing row too would put a second, false
     * pickup record on the order for the admin screens to find.
     *
     * @param array<string, mixed> $location
     */
    private function fillBillingFromPickup(
        ShippingInformationInterface $addressInformation,
        array $location,
        int $cartId
    ): void {
        $billing = $addressInformation->getBillingAddress();

        // `null` reads as a placeholder to PlaceholderAddress, and rightly —
        // but there is no object here to write the location into, so this half
        // of the check cannot be folded into it. Core creates the billing
        // address itself when none is sent.
        if ($billing === null || !$this->placeholderAddress->isPlaceholder($billing)) {
            return;
        }

        $this->applyPostalFields($billing, $location);
        $this->fillContactFromCustomer($billing, $cartId);
    }

    /**
     * @return array<string, mixed>
     * @throws LocalizedException
     */
    private function resolveLocation(string $type, ShippingInformationInterface $addressInformation): array
    {
        $extension = $addressInformation->getExtensionAttributes();
        $locationId = $extension !== null ? (int) $extension->getSpartrakPickupId() : 0;

        if ($locationId <= 0) {
            throw new LocalizedException(
                __('Please choose a pickup location before continuing.')
            );
        }

        $location = $type === PickupType::BRANCH
            ? $this->locationCatalog->getBranchById($locationId)
            : $this->locationCatalog->getDepotById($locationId);

        if ($location === null) {
            // Disabled or deleted between the page rendering and the shopper
            // submitting. Saying so is better than silently falling back to a
            // different location than the one they picked.
            throw new LocalizedException(
                __('The pickup location you selected is no longer available. Please choose another one.')
            );
        }

        return $location;
    }

    /**
     * The full treatment for the SHIPPING address: the location's geography
     * plus the markers that record which location it was.
     *
     * @param array<string, mixed> $location
     */
    private function apply(AddressInterface $address, string $type, array $location): void
    {
        $this->applyPostalFields($address, $location);

        $address->setSameAsBilling(0);

        $address->setData('spartrak_pickup_type', $type);
        $address->setData('spartrak_pickup_id', (int) $location['id']);
        // Snapshotted for the life of the order - see db_schema.xml.
        $address->setData('spartrak_pickup_name', (string) $location['name']);
        $address->setData('spartrak_pickup_address', (string) $location['address']);
    }

    /**
     * The location AS AN ADDRESS — and nothing about pickup.
     *
     * Split out of apply() so the billing address can be given the same
     * geography without also being stamped as a pickup destination; see
     * fillBillingFromPickup().
     *
     * @param array<string, mixed> $location
     */
    private function applyPostalFields(AddressInterface $address, array $location): void
    {
        $preserved = [];
        foreach (self::PRESERVED_FIELDS as $field) {
            $preserved[$field] = $address->getData($field);
        }

        $address->setStreet([(string) $location['address']]);

        // The governorate is the closest thing a pickup location has to a
        // city, and it is what a courier manifest needs. Falling back to the
        // location's own name keeps the field non-empty for a location whose
        // governorate an admin has not filled in yet - Magento requires a city.
        $city = (string) ($location['region'] ?? '');
        $address->setCity($city !== '' ? $city : (string) $location['name']);

        if (!empty($location['region_id'])) {
            $address->setRegionId((int) $location['region_id']);
            // region_id and the free-text region must agree, or the admin order
            // view prints one and the shipment label the other.
            $address->setRegion($city !== '' ? $city : null);
        }

        $address->setCountryId($this->defaultCountryId());

        // Egypt has no meaningful postcode for a coach depot, and the address
        // is not a postal one in any case. Blanked rather than invented: a
        // fabricated postcode would be printed on a label as though it meant
        // something. Whether it is REQUIRED is the store's own
        // general/country/optional_zip_countries setting to state, not this
        // plugin's to work around.
        $address->setPostcode('');

        foreach ($preserved as $field => $value) {
            $address->setData($field, $value);
        }

        // A pickup address is never one of the customer's saved addresses.
        $address->setCustomerAddressId(null);
        $address->setSaveInAddressBook(0);
    }

    /**
     * Fills the contact half of a pickup address from the signed-in customer.
     *
     * ===========================================================================
     * WHY THIS IS NEEDED, AND WHY IT IS A FALLBACK AND NOT AN OVERWRITE
     * ===========================================================================
     * apply() above preserves firstname, lastname, telephone and email off the
     * incoming address, because a pickup order still needs a person to hand the
     * parcel to. That works for a shopper who HAS an address: the checkout sent
     * one of theirs and those fields came with it.
     *
     * A shopper with an EMPTY ADDRESS BOOK sends none. Magento builds an empty
     * quote address for them (Magento_Checkout/js/model/checkout-data-resolver
     * ::applyShippingAddress, which falls back to new-customer-address carrying
     * nothing but the store's default country), so every preserved field is
     * blank — and the branch or depot they picked supplies the geography but not
     * the person.
     *
     * saveAddressInformation() does not notice: it validates only that a country
     * is set. Place-order does — Magento\Quote\Model\ValidationRules\
     * ShippingAddressValidationRule runs Quote\Address::validate(), which
     * requires a first name, a last name and a telephone. So the shopper would
     * have reached the payment step (the reported expectation) and then been
     * stopped at the very end with nothing on the pickup screens to explain it.
     *
     * The details come from the customer's own account, which is real data they
     * gave at registration: name from the account, and telephone from
     * `phone_number` — the attribute that IS their login on this storefront, so
     * a signed-in shopper always has one. Nothing is fabricated, and nothing is
     * asked for twice.
     *
     * ONLY EMPTY FIELDS ARE FILLED. A shopper who has an address book keeps the
     * contact details they chose for this order, including a different
     * telephone; the account is the fallback, never the authority.
     *
     * A GUEST gets nothing from this and is unaffected: guest checkout collects
     * its own name and phone in the address form, and there is no account to
     * read.
     */
    private function fillContactFromCustomer(AddressInterface $address, int $cartId): void
    {
        $customer = $this->resolveCustomer($cartId);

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
     * Read off the QUOTE rather than the session: this plugin is registered
     * globally, so it also runs for the REST endpoint, where there is no
     * frontend session to ask. The repository caches by id, so the load that
     * saveAddressInformation() is about to do itself is not repeated.
     */
    private function resolveCustomer(int $cartId): ?CustomerInterface
    {
        try {
            $quote = $this->cartRepository->getActive($cartId);
        } catch (NoSuchEntityException) {
            // The cart is gone or not active. Core's own getActive() is the
            // very next thing to run and reports it properly; swallowing it
            // here would only change which message the shopper sees.
            return null;
        }

        if (!$quote->getCustomerId()) {
            return null;
        }

        return $quote->getCustomer();
    }

    private function isBlank(?string $value): bool
    {
        return trim((string) $value) === '';
    }

    private function clear(AddressInterface $address): void
    {
        $address->setData('spartrak_pickup_type', null);
        $address->setData('spartrak_pickup_id', null);
        $address->setData('spartrak_pickup_name', null);
        $address->setData('spartrak_pickup_address', null);
    }

    /**
     * The store's configured default country, not a literal 'EG'.
     *
     * A pickup network is domestic by nature, but which country that is
     * belongs to the store's configuration, and it is already stated there.
     */
    private function defaultCountryId(): string
    {
        return (string) $this->scopeConfig->getValue(
            DirectoryHelper::XML_PATH_DEFAULT_COUNTRY,
            ScopeInterface::SCOPE_STORE
        );
    }
}
