/**
 * Spartrak_Checkout — which step the shopper is on.
 *
 * ===========================================================================
 * WHY THIS IS A MODEL AND NOT A METHOD ON A COMPONENT
 * ===========================================================================
 * Two components in the summary column need the same answer, for two different
 * reasons:
 *
 *   js/view/place-order          the single CTA changes its label and its
 *                                action with the step
 *   js/view/payment/discount     the promo panel renders on the payment step
 *                                only (Figma: 554:10780 draws it, 552:11748
 *                                and 551:10038 do not)
 *
 * Asking the question in one place keeps them from ever disagreeing about
 * where the shopper is, and means the argument below is recorded once
 * (CLAUDE.md section 9).
 *
 * ===========================================================================
 * WHY NOT stepNavigator.getActiveItemIndex()
 * ===========================================================================
 * That method returns an index into `steps().sort(sortItems)` — a SORTED array
 * — while `steps()` itself is in registration order. Using the index against
 * the unsorted array reads whichever step happens to sit at that position,
 * which is right only by luck and wrong as soon as a module registers a step
 * out of order.
 *
 * One-page checkout shows exactly one step at a time, so the honest question
 * is simply "is this the visible step". Asking it directly needs no index and
 * no assumption about ordering, and it stays reactive: both `steps()` and each
 * `isVisible()` are observables, so anything that reads through here
 * re-evaluates when the shopper moves between steps.
 *
 * `payment` is the code Magento_Checkout/js/view/payment registers itself
 * under, and `shipping` the one Magento_Checkout/js/view/shipping uses — both
 * are the values core passes to registerStep(), not names invented here.
 */
define(["Magento_Checkout/js/model/step-navigator"], function (stepNavigator) {
  "use strict";

  /**
   * @param {String} code
   * @return {Boolean}
   */
  function isActive(code) {
    return stepNavigator.steps().some(function (step) {
      return step.code === code && step.isVisible();
    });
  }

  return {
    /**
     * True while the shopper is on the payment step.
     *
     * @return {Boolean}
     */
    isPayment: function () {
      return isActive("payment");
    },

    /**
     * True while the shopper is on the shipping step.
     *
     * @return {Boolean}
     */
    isShipping: function () {
      return isActive("shipping");
    },
  };
});
