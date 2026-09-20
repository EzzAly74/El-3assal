<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAddress\Model\Validator;

use Magento\Customer\Model\Address as CustomerAddress;
use Magento\Customer\Model\Address\AbstractAddress;
use Magento\Customer\Model\Address\ValidatorInterface;
use Spartrak\CustomerAuth\Model\Phone\Normalizer;

/**
 * Both numbers on an address have to be Egyptian mobile numbers.
 *
 * `telephone` (رقم الموبايل) is required and must be reachable.
 * `additional_phone` (رقم اضافي) is optional, and must be reachable when given.
 *
 * ===========================================================================
 * ONE CLASS, BECAUSE IT IS ONE RULE ASKED TWICE
 * ===========================================================================
 * This started as `Validator\AdditionalPhone`, covering only the second field.
 * The first one had no format rule anywhere: core's
 * `Customer\Model\Address\Validator\General` checks that `telephone` is not
 * empty and nothing else, so `n/a`, an email address or a landline all saved —
 * on a store whose entire delivery process is a phone call, and whose sign-up
 * has enforced a real mobile number since the account was created.
 *
 * Splitting that across two validator classes would have meant two copies of
 * "read the value, fold the digits, decide" and two chances for them to
 * disagree about, say, a `+20` prefix. It is one question about two fields.
 *
 * ===========================================================================
 * THE RULE IS Spartrak_CustomerAuth's Phone\Normalizer, NOT A REGEX HERE
 * ===========================================================================
 * That class is the store's single definition of a usable mobile number — it
 * guards sign-up, sign-in and the phone-change OTP, where the number IS the
 * account identity. It folds Arabic-Indic and Persian digits to Latin,
 * understands `01…`, `+20…` and `0020…` alike, and then requires an Egyptian
 * mobile NSN (`1[0125]` + eight digits) because the number has to be able to
 * receive an SMS.
 *
 * Writing a second regex here would be a second answer to one question, and
 * the two would drift the first time a carrier prefix is added (CLAUDE.md §9).
 * `normalizeOrNull()` is the read-only form of that rule: it returns null
 * instead of throwing, so this validator reports its own field-specific
 * message rather than surfacing an authentication-flow one.
 *
 * The client side mirrors the same rule from the same place — see
 * `Spartrak_CustomerAuth/js/phone/egyptian-mobile`, which both the address
 * forms and the login/registration modal validate against. Server-side is the
 * authority; the browser copy only saves a round trip on a typo.
 *
 * ===========================================================================
 * `required` IS DELIBERATELY NOT RESTATED FOR telephone
 * ===========================================================================
 * `Validator\General` is already registered on the same composite and already
 * rejects an empty telephone with Magento's own wording. Adding a second
 * "required" here would print two messages for one empty box. So an empty
 * value returns no errors from THIS class and is caught by that one; only a
 * value that is present and wrong is this class's business.
 *
 * ===========================================================================
 * WHY A ValidatorInterface AND NOT A PLUGIN OR AN OBSERVER
 * ===========================================================================
 * `Magento\Customer\Model\Address\CompositeValidator` is reached from
 * `AbstractAddress::validate()`, which `AddressRepository::save()` calls before
 * it writes. That single registration therefore covers every door onto the
 * address book at once: My Account (core's `customer/address/formPost`), the
 * checkout's `Spartrak\Checkout\Controller\Address\Save`, the admin customer
 * form and the REST API.
 *
 * A plugin on the repository would have covered the same ground with more code;
 * an observer on `*_save_before` would have fired after the repository had
 * already validated (the sequencing trap recorded in full on
 * Plugin\FillCityOnAddressRepositorySave).
 *
 * ===========================================================================
 * IT DELIBERATELY STOPS AT THE ADDRESS BOOK — NOT THE QUOTE
 * ===========================================================================
 * `AbstractAddress` is also the parent of `Quote\Model\Quote\Address`, so
 * without the guard in validate() below this rule ALSO ran inside
 * `QuoteValidator::validateBeforeSubmit()` — i.e. at place-order.
 *
 * It did, and it was wrong. Measured on the deployed store: a shopper uploaded
 * an InstaPay transfer proof six times in four minutes, and every attempt
 * failed with
 *
 *     Please check the billing address information.
 *     من فضلك أدخل رقم موبايل مصري صحيح، مثال 01012345678.
 *
 * Their address had been saved earlier — before this rule existed — with a
 * number that no longer passes. The checkout draws no billing address form
 * (Spartrak\Checkout\Plugin\Checkout\UseShippingAddressForBilling copies
 * shipping onto billing precisely because the design never asks for one), so
 * the message named a field on a screen the shopper could not reach, about an
 * address they had no way to correct from where they were standing. They had
 * already paid.
 *
 * That is the exact failure this project has already ruled out once, in
 * Spartrak\Checkout\Controller\Address\Save::assertRegionChosen(): "a message
 * that names a field the shopper cannot see, on a screen that is not the one
 * they broke". The answer there was to enforce at the point of entry, and it is
 * the answer here.
 *
 * SO THE RULE GUARDS WRITES, NOT SUBMISSION. Every path that stores a phone
 * number on an address goes through AddressRepository::save() and is checked,
 * with the message landing beside the field being typed into. A quote assembled
 * from an address that was already stored is not re-litigated at the till.
 *
 * WHAT THIS LEAVES OPEN, stated rather than glossed: an address written before
 * this rule existed keeps its bad number until somebody edits it, and that
 * number reaches the order. The alternative was refusing to sell to that
 * shopper with no way for them to fix it, which is worse — and the number is on
 * the order for whoever calls them. `bin/magento` cannot run from the
 * development machine, so the repository carries no data migration for this;
 * the README has the query that finds the affected rows.
 */
class PhoneNumbers implements ValidatorInterface
{
    private const TELEPHONE = 'telephone';
    private const ADDITIONAL_PHONE = 'additional_phone';

    public function __construct(
        private readonly Normalizer $normalizer
    ) {
    }

    /**
     * @param AbstractAddress $address
     * @return array<int, \Magento\Framework\Phrase>
     */
    public function validate(AbstractAddress $address)
    {
        /**
         * The address book only. A quote address inherits the same base class
         * and would otherwise be re-checked at place-order, where the shopper
         * cannot reach the field — see the header for the order this blocked
         * after the money had already been sent.
         *
         * `instanceof` on the concrete model rather than a flag on the address:
         * the two models ARE the distinction being drawn, and asking the object
         * what it is cannot fall out of step with anything.
         */
        if (!$address instanceof CustomerAddress) {
            return [];
        }

        $errors = [];

        $telephone = $this->read($address, self::TELEPHONE);

        // Empty is Validator\General's to report, not ours. See the header.
        if ($telephone !== '' && $this->normalizer->normalizeOrNull($telephone) === null) {
            // The same sentence sign-up and sign-in use, so a shopper who has
            // already met this rule once meets the same words again.
            $errors[] = __('Please enter a valid Egyptian mobile number, for example 01012345678.');
        }

        $additional = $this->read($address, self::ADDITIONAL_PHONE);

        // Absent is correct. This is the one optional field on the form —
        // Figma draws it without an asterisk (557:5173).
        if ($additional !== '' && $this->normalizer->normalizeOrNull($additional) === null) {
            $errors[] = __(
                'Please enter a valid Egyptian mobile number for the additional number, '
                . 'for example 01012345678, or leave it empty.'
            );
        }

        return $errors;
    }

    /**
     * Read one value from wherever this particular address is carrying it.
     *
     * Two places, because the two address models store `additional_phone`
     * differently and this validator runs against both:
     *
     *   quote address     posted by the checkout as
     *                     `custom_attributes: {additional_phone: "…"}`, and only
     *                     moved onto the flat column later, by
     *                     Observer\FlattenAdditionalPhone on
     *                     `sales_quote_address_save_before` — which is AFTER
     *                     validation. So at this moment the custom attribute is
     *                     the only copy.
     *   customer address  a real EAV attribute, flattened onto the model by
     *                     Address::updateData() before AddressRepository
     *                     validates, so `getData()` has it.
     *
     * Checked in that order and not the reverse: when both are present the
     * custom attribute is the one that came from this request. `telephone` is a
     * core column on both models and only ever answers to the second branch,
     * which costs one null check to keep the two fields on one code path.
     */
    private function read(AbstractAddress $address, string $attributeCode): string
    {
        $attribute = $address->getCustomAttribute($attributeCode);

        if ($attribute !== null) {
            $value = $attribute->getValue();

            return is_scalar($value) ? trim((string) $value) : '';
        }

        $value = $address->getData($attributeCode);

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
