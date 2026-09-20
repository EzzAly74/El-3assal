/**
 * Spartrak_Checkout — the coupon panel's component.
 *
 * ===========================================================================
 * ONE OVERRIDE: EACH ATTEMPT SHOWS ITS OWN RESULT, AND ONLY ITS OWN
 * ===========================================================================
 * Magento_SalesRule/js/action/cancel-coupon clears the message container
 * before it removes a code. Its sibling set-coupon-code does NOT — it only
 * ever ADDS, on both the success and the failure path:
 *
 *     .done(...)  messageContainer.addSuccessMessage({ message: message })
 *     .fail(...)  errorProcessor.process(response, messageContainer)
 *
 * Core gets away with that because Magento_Ui/js/view/messages wipes the
 * region off the screen five seconds after anything lands in it, so a stale
 * message is never on screen long enough to collide with the next one. That
 * timer is deliberately stood down for this panel — see discount-messages.js
 * for the two reasons — which leaves the stacking visible:
 *
 *     type a bad code  -> "The coupon code isn't valid..."   (red, stays)
 *     fix it and apply -> "Your coupon was successfully applied."
 *                         ...rendered UNDERNEATH the error that is no longer
 *                         true, because Magento_Ui/messages.html prints every
 *                         error in the container and then every success.
 *
 * So the container is emptied at the start of each attempt. That is the same
 * thing cancel-coupon already does for the opposite action, applied to the one
 * core left out — not a new policy.
 *
 * Cleared BEFORE validate() on purpose: a shopper who empties the field and
 * presses apply has withdrawn the previous attempt, and leaving its verdict on
 * screen next to a fresh field-level error is two contradictory statements
 * about one input.
 *
 * NOTHING ELSE IS TOUCHED. apply(), cancel() and validate() still run core's
 * set-coupon-code / cancel-coupon actions, so the code is still revalidated
 * against the quote server-side and the totals still recollect (CLAUDE.md
 * sections 2 and 9).
 *
 * ===========================================================================
 * THE PANEL BELONGS TO THE PAYMENT STEP, NOT TO THE COLUMN
 * ===========================================================================
 * The move out of `afterMethods` and into the summary column (see
 * Spartrak_Checkout's checkout_index_index.xml) put the panel somewhere that
 * renders on EVERY step — so the coupon form, which core only ever showed
 * alongside the payment methods, started appearing on the shipping step too.
 * Read off the file: the payment frame's summary column (554:10780) holds the
 * order summary AND the promo container; the shipping frame's (552:11748) and
 * the billing frame's (551:10038) hold the order summary alone.
 *
 * So the panel keeps the POSITION the design gives it and regains the STEP
 * core gave it. `isPaymentStep` is what the template gates on; the answer
 * itself comes from js/model/checkout-step, which the CTA sitting directly
 * above this panel already reads, so the two can never disagree about which
 * step is on screen.
 *
 * GATED WITH `ko if`, NOT `visible`. A hidden form is still built, still bound,
 * still holds a labelled text input and two buttons in the accessibility tree,
 * and `#discount-form` would be a second form in the document that a shopper
 * on the shipping step could tab into. `if` takes the subtree out entirely and
 * puts it back on arrival — and, because the component instance survives, the
 * coupon state, its messages and its captcha child survive with it.
 */
define([
  "Magento_SalesRule/js/view/payment/discount",
  "Magento_SalesRule/js/model/payment/discount-messages",
  "Spartrak_Checkout/js/model/checkout-step",
], function (Component, messageContainer, checkoutStep) {
  "use strict";

  return Component.extend({
    /** @inheritdoc */
    apply: function () {
      messageContainer.clear();

      return this._super();
    },

    /**
     * @return {Boolean}
     */
    isPaymentStep: function () {
      return checkoutStep.isPayment();
    },
  });
});
