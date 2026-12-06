/**
 * Spartrak_B2bPricing — the business quantity stepper's two buttons.
 *
 * The control is a native <input type="number"> carrying min, step and max
 * from Magento's stock rules (theme Magento_Catalog/templates/product/view/
 * addtocart.phtml), so the browser's stepUp()/stepDown() already know the
 * increments and the limits; this only connects the buttons to them. One
 * delegated listener, no dependencies.
 */
define([], function () {
    'use strict';

    return function (config, element) {
        var input = element.querySelector('input[type="number"]');

        if (!input) {
            return;
        }

        element.addEventListener('click', function (event) {
            var button = event.target.closest('[data-step]');

            if (!button || !element.contains(button)) {
                return;
            }

            var before = input.value;

            if (button.getAttribute('data-step') === '1') {
                input.stepUp();
            } else {
                input.stepDown();
            }

            // At a limit the value does not move; announcing a change then
            // would make the cart post the quantity it already has.
            if (input.value !== before) {
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
    };
});
