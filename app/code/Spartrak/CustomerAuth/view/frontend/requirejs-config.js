/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 *
 * Teaches Magento's two validation registries the one rule this module owns:
 * "is this an Egyptian mobile number?".
 *
 * Both entries are MIXINS rather than `deps`, so the rule is defined when a
 * validator is loaded — i.e. on pages that have a form — instead of on every
 * page of the storefront (CLAUDE.md §4). Each mixin is an adapter of a few
 * lines; the predicate and the message live once, in
 * `Spartrak_CustomerAuth/js/phone/egyptian-mobile`, which is also what the
 * login/registration modal calls.
 *
 * `mage/validation`                        ordinary templates — the account
 *                                          address form's `data-validate`.
 * `Magento_Ui/js/lib/validation/validator` UI components — the checkout address
 *                                          form's jsLayout `validation`.
 *
 * They are two registries in core, not two rules here; see ui-rule-mixin.js.
 */
var config = {
    config: {
        mixins: {
            'mage/validation': {
                'Spartrak_CustomerAuth/js/validation/mage-rule-mixin': true
            },
            'Magento_Ui/js/lib/validation/validator': {
                'Spartrak_CustomerAuth/js/validation/ui-rule-mixin': true
            }
        }
    }
};
