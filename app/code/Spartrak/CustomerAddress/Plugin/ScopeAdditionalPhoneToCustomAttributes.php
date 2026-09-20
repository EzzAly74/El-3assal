<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAddress\Plugin;

use Magento\Checkout\Block\Checkout\LayoutProcessor;

/**
 * Re-points the checkout's additional-phone field at `custom_attributes`.
 *
 * ===========================================================================
 * THIS RAN AGAINST A FIELD THAT WAS NOT THERE
 * ===========================================================================
 * Every `isset()` below was false, on every checkout, from the day the file was
 * written. It was reported as "I can't edit the additional number in checkout",
 * with a screenshot of the dialog showing five fields and no رقم اضافي.
 *
 * The header used to say the field "appears by itself" because
 * `customer_register_address` is in the attribute's used_in_forms. That gets it
 * into the collection LayoutProcessor::getAddressAttributes() iterates, and the
 * loop then throws it away:
 *
 *     if ($attribute->getIsUserDefined()) {
 *         continue;
 *     }
 *
 * — and AddAdditionalPhoneAttribute registered it as user-defined.
 * Setup\Patch\Data\RepairAdditionalPhoneRegistration clears that flag; from
 * there the sentence is true and the rest of this header describes what then
 * has to be fixed about the field.
 *
 * NOTHING BELOW CHANGED when the flag did. The code was always right about the
 * field it would find - it simply never found one, which is exactly the class of
 * bug this module's README warns about: every link in this chain fails silently,
 * so a broken one upstream looks like working code downstream.
 *
 * AttributeMerger assigns every field a flat dataScope of
 * `<prefix>.<attributeCode>`, and Magento_Checkout/js/model/new-customer-address
 * maps a HARDCODED list of address properties onto the object it sends. That
 * list has no `additional_phone` in it, so a field at
 * `shippingAddress.additional_phone` is dropped by the browser before a request
 * is ever made - silently, with no console error and nothing in the payload.
 *
 * The one extension point that mapper does forward is
 * `customAttributes: addressData['custom_attributes']`. So the field is moved
 * under that key, which is the supported route for any non-core address field.
 * Spartrak\CustomerAddress\Plugin\AllowAdditionalPhoneOnQuoteAddress then makes
 * the quote address willing to accept it, and Observer\FlattenAdditionalPhone
 * lands it on the column.
 *
 * All three are required. Any one missing and the value disappears at a
 * different point in the chain, each time without an error.
 *
 * ===========================================================================
 * IT ALSO ATTACHES THE FIELD'S OWN VALIDATION, AND NOTHING ELSE
 * ===========================================================================
 * The rules travel with the field because they describe the VALUE, not the
 * form: `max_text_length` is the column's width and `spartrak-egyptian-mobile`
 * is what a phone number on this store is. Both hold on the billing forms this
 * plugin also reaches, which Spartrak_Checkout's layout plugin does not.
 *
 * Label and position are deliberately NOT set here — see rescope() for the
 * duplicate-label defect that came of doing so.
 */
class ScopeAdditionalPhoneToCustomAttributes
{
    private const ATTRIBUTE_CODE = 'additional_phone';

    /**
     * Every address fieldset the checkout builds. Shipping and billing are
     * separate component trees with separate dataScopes, and a shopper may
     * enter a different second contact for each.
     *
     * The billing forms are keyed by payment method code at runtime, so they
     * are found by walking rather than by a fixed path.
     */
    public function afterProcess(LayoutProcessor $subject, array $jsLayout): array
    {
        $shippingPath = &$jsLayout['components']['checkout']['children']['steps']['children']
            ['shipping-step']['children']['shippingAddress']['children']['shipping-address-fieldset']
            ['children'];

        if (isset($shippingPath[self::ATTRIBUTE_CODE])) {
            $shippingPath[self::ATTRIBUTE_CODE] = $this->rescope(
                $shippingPath[self::ATTRIBUTE_CODE],
                'shippingAddress'
            );
        }

        $billingRoot = &$jsLayout['components']['checkout']['children']['steps']['children']
            ['billing-step']['children']['payment']['children']['payments-list']['children'];

        if (is_array($billingRoot)) {
            foreach ($billingRoot as $formKey => &$form) {
                $fields = &$form['children']['form-fields']['children'];

                if (isset($fields[self::ATTRIBUTE_CODE])) {
                    // The billing dataScope is the form's own key minus the
                    // '-form' suffix Magento appends - the same derivation
                    // AttributeMerger used when it built the fieldset.
                    $fields[self::ATTRIBUTE_CODE] = $this->rescope(
                        $fields[self::ATTRIBUTE_CODE],
                        'billingAddress' . $this->billingSuffix((string) $formKey)
                    );
                }

                unset($fields);
            }

            unset($form);
        }

        return $jsLayout;
    }

    /**
     * @param array<string, mixed> $field
     * @return array<string, mixed>
     */
    private function rescope(array $field, string $prefix): array
    {
        $field['dataScope'] = $prefix . '.custom_attributes.' . self::ATTRIBUTE_CODE;

        /**
         * ===================================================================
         * THE LABEL AND THE ORDER ARE NOT THIS PLUGIN'S BUSINESS
         * ===================================================================
         * This used to set `label => 'Additional phone'` and `sortOrder => 145`
         * as well. Both were then the SECOND answer to a question
         * Spartrak\Checkout\Plugin\Checkout\AddressFormLayout already answers for
         * every field on that form — `'Additional number'` at sortOrder 60,
         * directly beneath telephone, which is what Figma draws (557:4731).
         *
         * And this one won. Magento composes `after` plugins in ascending
         * sortOrder, so the one declared at 100 here ran last and overwrote the
         * checkout's own label — leaving the storefront with two names for one
         * field: "Additional number" in My Account and on Figma, "Additional
         * phone" in the checkout. Both happen to translate to رقم اضافي, which
         * is exactly why it survived: it was invisible in the primary locale.
         *
         * So presentation goes back to the plugin that owns presentation, and
         * this one keeps the single job its name states. On the BILLING forms —
         * which AddressFormLayout does not reshape, because this storefront
         * bills to the shipping address — the field now falls back to the
         * attribute's own frontend label, which is a correct Arabic label
         * rather than a hardcoded second one.
         */

        /**
         * Optional by design - a shopper with one number must not be blocked -
         * but checked when it IS given.
         *
         * `spartrak-egyptian-mobile` passes an empty value and judges only a
         * value that is there, so "optional" and "must be a real number" are
         * both true with no `required-entry` anywhere near it. It is registered
         * with the checkout's validator by Spartrak_CustomerAuth's
         * requirejs-config, from the same predicate the account address form and
         * the login modal use; the server-side half is
         * Spartrak\CustomerAddress\Model\Validator\PhoneNumbers, which is the
         * authority.
         *
         * The length cap stays: the column is varchar(32), and a rule that only
         * checks shape would let a paste overflow it.
         */
        $field['validation'] = array_merge(
            $field['validation'] ?? [],
            [
                'max_text_length' => 32,
                'spartrak-egyptian-mobile' => true,
            ]
        );

        return $field;
    }

    /**
     * `checkmo-form` -> `checkmo`, and a shared form -> ''.
     */
    private function billingSuffix(string $formKey): string
    {
        if (!str_ends_with($formKey, '-form')) {
            return '';
        }

        $method = substr($formKey, 0, -strlen('-form'));

        return $method === '' ? '' : ('-' . $method);
    }
}
