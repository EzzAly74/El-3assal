/**
 * Magento's validation widget, with ONE option changed: where the error goes.
 *
 * ===========================================================================
 * WHAT WAS WRONG
 * ===========================================================================
 * Reported with a screenshot of the account card: a malformed email address
 * printed "Please enter a valid email address (Ex: johndoe@domain.com)." in red
 * INSIDE the 48px input band, beside the value, in English.
 *
 * That is where core puts it. mage/validation's default errorPlacement ends in
 *
 *     errorPlacement.after(error)      // errorPlacement === the element
 *
 * so the message is inserted as the input's next sibling — and this theme's
 * input lives inside `.spartrak-account-field__band`, which is a 48px
 * `display: flex` row with `overflow: hidden`. The message therefore became a
 * FLEX ITEM sharing the band with the value it was complaining about, squeezing
 * the input and being clipped by the band's own overflow.
 *
 * No amount of colour or type work fixes that, because the defect is the
 * message's POSITION IN THE DOM, not its styling.
 *
 * ===========================================================================
 * WHY THIS AND NOT THE `.addon` HOOK
 * ===========================================================================
 * core does offer a structural hook — `element.closest('.addon')`, which moves
 * the error after the wrapper instead of after the input. Adding `addon` to the
 * band would have been one attribute.
 *
 * It was rejected on inspection: `.addon` carries styling of its own in
 * lib/web/css/source/lib/_forms.less — `inline-flex`, `width: 100%`,
 * `flex-basis: 100%` and an `order` on every descendant input — emitted
 * wherever the form-field mixin is invoked with a `.field` ancestor. Taking a
 * class for its JS behaviour and then having to out-specify the CSS that comes
 * with it is the specificity war CLAUDE.md section 9 rules out, and whether it
 * lands at all depends on Porto's compiled output rather than on anything this
 * theme states.
 *
 * Naming the container we actually own says the same thing with no borrowed
 * styling and no dependency on which branch of core's placement logic wins.
 *
 * ===========================================================================
 * IT REPLACES NO BEHAVIOUR
 * ===========================================================================
 * This is `$form.validation(options)` — the platform's own widget, with every
 * rule, message and trigger it ships. It is not a reimplementation, and it adds
 * no library: mage/validation was already being loaded on these pages by the
 * `"validation": {}` initialiser this stands in for. One option is passed that
 * JSON could not express, because errorPlacement is a function.
 *
 * Applies to the account card AND the address dialog, which are built from the
 * same `.spartrak-account-field` component — so the two cannot drift into
 * placing their errors differently.
 *
 * ===========================================================================
 * `submitOnce` — ONE PRESS, ONE ADDRESS
 * ===========================================================================
 * Opt-in through the initialiser's config, because it is only correct for a
 * form that NAVIGATES on submit. The address form does: it posts to core's
 * `customer/address/formPost` as a real form, so the page is on its way out and
 * the controls can be locked for good.
 *
 * Reported defect: pressing "اضف عنوان جديد" twice creates two identical
 * addresses, and pressing "حفظ العنوان" twice fires two saves of the same edit.
 * A browser gives no feedback between the click and the new document — on a
 * slow connection that gap is seconds long, and pressing again is the natural
 * thing to do.
 *
 * The account card does NOT opt in: its submit is gated behind an OTP/password
 * dialog that re-submits the form itself, and locking the button on the first
 * press would lock it before that gate had run.
 */
define(["jquery", "mage/validation"], function ($) {
  "use strict";

  /**
   * The field wrapper this theme draws, if the input is inside one.
   *
   * `.spartrak-account-field` is a column flex container with a 6px gap, so
   * appending puts the message under the band with the spacing the component
   * already defines — in flow, reserving its own height, which is what keeps a
   * validation error from shifting the layout around it.
   *
   * OVERRIDABLE, because the account field is not the theme's only field of
   * that shape. `.spartrak-instapay__field` is the same construction — column
   * flex, 6px gap — and the InstaPay transfer form passes it rather than
   * either growing a second copy of this file or having this one accumulate a
   * list of component names it does not own. A form states which of its own
   * wrappers the message belongs in; this file stays generic.
   */
  var DEFAULT_WRAPPER = ".spartrak-account-field";

  return function (config, element) {
    var $form = $(element),
      wrapper = (config && config.errorWrapper) || DEFAULT_WRAPPER,
      submitting = false;

    $form.validation(
      $.extend({}, config, {
        /**
         * =====================================================================
         * VALIDATE ON BLUR, NOT ONLY ON SUBMIT
         * =====================================================================
         * Reported on the InstaPay transfer form: the rule fires, the message
         * is right, but nothing appears until the shopper presses the button.
         * That is not the rule failing — it is `mage/validation`'s own defaults:
         *
         *     onfocusout: false,
         *     onkeyup: false,
         *     onclick: false,
         *
         * With all three off, the only trigger left is submit. On a form whose
         * submit NAVIGATES that is the worst possible moment to be told: the
         * page goes, comes back, and the shopper re-reads a form they thought
         * they had finished.
         *
         * RESTORED TO THE PLUGIN'S OWN HANDLERS, not to hand-written ones,
         * because jQuery Validate's defaults already encode the two judgements
         * that make this helpful rather than naggy:
         *
         *   onfocusout  skips a field that is empty AND has never been
         *               submitted, so tabbing through a blank form does not
         *               light it up red. A field with something WRONG in it is
         *               checked the moment focus leaves.
         *   onkeyup     only re-checks a field already invalid or already
         *               submitted — so the error clears itself as the shopper
         *               corrects it, and never appears mid-word on a field they
         *               are still typing for the first time.
         *
         * `true` would not work here: jQuery Validate calls these as
         * `settings[eventType].call(validator, element, event)`, so the value
         * has to be the function. `onclick` stays off — it fires on every
         * checkbox and radio and there is nothing on these forms that benefits.
         */
        onfocusout: $.validator.defaults.onfocusout,
        onkeyup: $.validator.defaults.onkeyup,
        /**
         * @param {jQuery} error
         * @param {jQuery} field
         */
        errorPlacement: function (error, field) {
          var host = field.closest(wrapper);

          if (host.length) {
            host.append(error);

            return;
          }

          // Not one of this theme's fields — core's own final placement, so
          // anything else on the form behaves exactly as it did before.
          field.after(error);
        },
      }),
    );

    if (!config || !config.submitOnce) {
      return;
    }

    /**
     * =====================================================================
     * BOUND AFTER `.validation()`, AND THAT ORDERING IS THE WHOLE TRICK
     * =====================================================================
     * jQuery Validate binds its own `submit.validate` on this same element
     * when `.validation()` runs above. jQuery fires handlers on one element
     * in binding order, so that one runs FIRST, and on an invalid form it
     * `return false`s — which is jQuery's shorthand for preventDefault()
     * plus stopPropagation(). Propagation is irrelevant here (same element);
     * the prevented default is the signal.
     *
     * So `isDefaultPrevented()` answers "did validation just refuse this
     * submit?" without asking the validator anything, without running the
     * rules a second time, and without a `submitHandler` that would take
     * over the submit itself.
     *
     * The alternative — locking on `click` — would have disabled the button
     * on a form that then failed validation and never went anywhere.
     */
    $form.on("submit", function (event) {
      if (event.isDefaultPrevented()) {
        return;
      }

      if (submitting) {
        event.preventDefault();

        return;
      }

      submitting = true;

      /*
       * `[type="submit"]`, not one named class: the form has one submit
       * control today and a future second one must not become the hole this
       * closes. Left disabled on purpose — the document is being replaced.
       *
       * THE FLAG ABOVE IS WHAT PREVENTS THE DUPLICATE; this is the feedback.
       * Disabling a submit control during its own submit event drops its
       * name/value from the payload, which is harmless here only because the
       * address form's button carries neither — and stating the guarantee in
       * terms of the flag means it holds even if one day it does.
       */
      $form
        .find('[type="submit"]')
        .prop("disabled", true)
        .attr("aria-busy", "true");
    });
  };
});
