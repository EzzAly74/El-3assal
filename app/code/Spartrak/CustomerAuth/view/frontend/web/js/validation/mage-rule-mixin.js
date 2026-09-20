/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 *
 * Registers `spartrak-egyptian-mobile` with Magento's jQuery validation widget,
 * so any template can ask for it in `data-validate`.
 *
 * ===========================================================================
 * A MIXIN, NOT A `deps` ENTRY
 * ===========================================================================
 * The obvious alternative is listing a registration module in requirejs-config's
 * `deps`, which loads it on EVERY page of the storefront — homepage, category,
 * product — to define a rule that only three forms ever use.
 *
 * A mixin on `mage/validation` runs exactly when that module is required, which
 * is exactly when a form with validation exists. Pages with no such form pay
 * nothing (CLAUDE.md §4).
 *
 * ===========================================================================
 * IT DOES NOT DEFINE THE RULE
 * ===========================================================================
 * The predicate and the message are `Spartrak_CustomerAuth/js/phone/egyptian-mobile`,
 * which is also what the checkout's UI-component validator and the auth modal
 * use. This file is the adapter between that one answer and jQuery Validate's
 * registry — see the shared module's header for why there is only one answer.
 */
define([
    'jquery',
    'Spartrak_CustomerAuth/js/phone/egyptian-mobile'
], function ($, egyptianMobile) {
    'use strict';

    return function (validation) {
        /**
         * An EMPTY value passes. Whether the field may be empty is the field's
         * own question, answered by `required` beside this rule — the mobile
         * number has it, the additional number does not. A format rule that
         * also enforced presence would make the optional field mandatory.
         *
         * `$.validator.addMethod` is idempotent for our purposes: a second call
         * with the same id replaces the identical handler, so re-applying the
         * mixin cannot produce two rules.
         */
        $.validator.addMethod(
            'spartrak-egyptian-mobile',
            function (value) {
                return egyptianMobile.isValid(value);
            },
            function () {
                return egyptianMobile.message();
            }
        );

        return validation;
    };
});
