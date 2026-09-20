/**
 * Spartrak_Checkout — the coupon panel's message region.
 *
 * ===========================================================================
 * WHY THIS EXISTS: THE FEEDBACK USED TO ERASE ITSELF AFTER FIVE SECONDS
 * ===========================================================================
 * Magento_Ui/js/view/messages — which Magento_SalesRule/js/view/payment/
 * discount-messages extends, and which this in turn extends — ends with:
 *
 *     listens: { isHidden: 'onHiddenChange' },
 *     hideTimeout: 5000,
 *
 *     onHiddenChange: function (isHidden) {
 *         if (isHidden) {
 *             setTimeout(function () {
 *                 $(this.selector).hide('slow');
 *             }.bind(this), this.hideTimeout);
 *         }
 *     }
 *
 * `isHidden` is set from `hasMessages()` in isVisible(), so it goes TRUE when a
 * message ARRIVES (core's naming is inverted here, which is part of why this
 * reads as a surprise). Five seconds later jQuery slides the container away and
 * leaves an inline `display: none` on it. That is the reported defect: the
 * coupon result vanishes on its own while the shopper is still reading it.
 *
 * TWO REASONS IT IS WRONG HERE, not merely unwanted:
 *
 *  1. THE MESSAGE IS PART OF A STATE, NOT A TOAST. Figma composes it inside
 *     the promo container (554:12081, a child of the same 554:12083 stack as
 *     the input row), in `text/success`, directly under the applied plate. It
 *     describes a condition of the quote that is still true five seconds
 *     later, so a timer is the wrong lifetime for it. It clears when the
 *     condition changes — Magento_SalesRule/js/action/cancel-coupon already
 *     calls messageContainer.clear() before removing a code, and this module's
 *     discount.js does the same before applying one.
 *
 *  2. `$(this.selector)` IS A GLOBAL SELECTOR. `[data-role=checkout-messages]`
 *     matches EVERY message region on the checkout, not this component's own
 *     node — so the coupon panel's five-second timer was also hiding the
 *     checkout's main message area, taking unrelated errors down with it.
 *
 * `hideTimeout` could not express this: the value is fed straight to
 * setTimeout, so there is no number that means "never" — 0 hides it sooner,
 * not later. Standing the handler down is the whole override.
 *
 * This is a PRESENTATION decision and it is made in the presentation layer:
 * Magento's message model, the coupon actions and the totals recollection are
 * untouched, and the messages themselves are still core's own words about what
 * actually happened to the code (CLAUDE.md sections 2 and 9).
 */
define([
    'Magento_SalesRule/js/view/payment/discount-messages'
], function (Component) {
    'use strict';

    return Component.extend({
        /**
         * The coupon result stays until the next coupon action replaces it.
         *
         * Deliberately does NOT call _super(): the parent's entire body is the
         * auto-hide timer this override exists to stop.
         */
        onHiddenChange: function () {
            return this;
        }
    });
});
