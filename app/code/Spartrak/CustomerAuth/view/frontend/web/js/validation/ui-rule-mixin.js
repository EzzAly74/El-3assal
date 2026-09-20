/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 *
 * Registers `spartrak-egyptian-mobile` with the checkout's validator, so a
 * jsLayout `validation` entry can ask for it.
 *
 * ===========================================================================
 * WHY THIS IS A SECOND FILE AND NOT A DUPLICATED RULE
 * ===========================================================================
 * Magento has two validation registries and the checkout uses the other one.
 * `mage/validation` extends jQuery Validate and serves ordinary templates;
 * `Magento_Ui/js/lib/validation/validator` serves UI components, keeps its own
 * `rules` map, and knows nothing about `$.validator`. A rule added to one is
 * invisible to the other.
 *
 * So there are two REGISTRATIONS — which is core's shape, not a choice — of ONE
 * rule. Both adapters are three lines around
 * `Spartrak_CustomerAuth/js/phone/egyptian-mobile`, which is where the predicate
 * and the message actually live. Nothing about "what is a valid number" is
 * stated twice.
 *
 * A mixin rather than a `deps` entry, for the same reason as its sibling: it
 * loads with the validator, on the pages that have one.
 */
define([
    'Spartrak_CustomerAuth/js/phone/egyptian-mobile'
], function (egyptianMobile) {
    'use strict';

    return function (validator) {
        /**
         * An EMPTY value passes; `required` is a separate rule on the fields
         * that need it. The checkout's `telephone` carries both, and
         * `additional_phone` carries only this one — which is what makes it the
         * optional field Figma draws without an asterisk (557:5173).
         *
         * The message is resolved at REGISTRATION time by calling through to the
         * shared module, which reads `mage/translate` at that moment — later than
         * module definition, which is the point of it being a function there.
         */
        validator.addRule(
            'spartrak-egyptian-mobile',
            function (value) {
                return egyptianMobile.isValid(value);
            },
            egyptianMobile.message()
        );

        return validator;
    };
});
