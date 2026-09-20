/**
 * Spartrak — gives the shipping step access to the delivery mode.
 *
 * The theme's shipping.html needs to know whether the shopper is delivering or
 * collecting, so it can show the address book or the location list. A Knockout
 * template can only bind to its own component, and this state deliberately
 * lives outside any one component (see js/model/delivery-mode for why), so the
 * component needs a handle on it.
 *
 * A MIXIN, NOT A SUBCLASS OR A PREFERENCE. Magento_Checkout/js/view/shipping is
 * a large component that owns the address form, the address list, validation
 * and the step transition. Extending it by hand would freeze all of that at the
 * version it was copied from; a mixin adds one property and leaves the rest to
 * core forever.
 *
 * It is one line of behaviour, and that is the point.
 */
define([
  "jquery",
  "ko",
  // Magento_CUSTOMER, not Magento_Checkout. The address book belongs to the
  // customer module even though only the checkout reads it here, and the
  // wrong namespace 404s - which RequireJS reports as a script error that
  // aborts the whole component, leaving the checkout on its spinner forever.
  "Magento_Customer/js/model/address-list",
  "Magento_Customer/js/model/customer",
  "Magento_Checkout/js/model/quote",
  "Magento_Checkout/js/model/shipping-service",
  "Spartrak_Checkout/js/model/delivery-mode",
  "mage/translate",
], function (
  $,
  ko,
  addressList,
  customer,
  quote,
  shippingService,
  deliveryMode,
  $t,
) {
  "use strict";

  /**
   * The rates the shipping-method CARDS are allowed to show, hoisted out of
   * the class body so the composite below can READ it instead of restating
   * its filter. These are module-scope computeds either way — the class body
   * evaluates its property values once, at define time, so a `this.` inside
   * one would not be the component (which is why every one of them reaches
   * for its own dependency directly).
   */
  var deliveryRates = ko.computed(function () {
      return shippingService
        .getShippingRates()()
        .filter(function (rate) {
          return (
            deliveryMode.modeForCarrier(rate["carrier_code"]) ===
            deliveryMode.DELIVERY
          );
        });
    }),
    hasAddresses = ko.computed(function () {
      return addressList().length > 0;
    });

  return function (Shipping) {
    return Shipping.extend({
      /**
       * The shared model, exposed by name for the template.
       *
       * Not an observable of its own: the model's members already are
       * observables, so binding to `spartrakMode.isDelivery()` tracks
       * changes without this component holding a duplicate of the state
       * that could fall out of step with it.
       */
      spartrakMode: deliveryMode,

      /**
       * Whether the shopper has any address to choose from.
       *
       * Figma has two different screens for this - a list (549:2753) and
       * a van illustration with an invitation to add one (557:4898) - and
       * the template needs a single boolean to pick between them.
       *
       * `address-list` is Magento's own observable array of the addresses
       * offered on this checkout: the customer's saved book plus anything
       * added during the session. Reading it, rather than counting
       * `checkoutConfig.customerData.addresses` once at load, is what
       * makes the empty state disappear the moment the first address is
       * saved - without a page reload and without this component
       * subscribing to anything itself.
       *
       * @return {Boolean}
       */
      spartrakHasAddresses: hasAddresses,

      /**
       * The rates the shipping-method CARDS are allowed to show.
       *
       * ===================================================================
       * WHY THE FULL RATE LIST IS THE WRONG SOURCE
       * ===================================================================
       * The pickup carriers are ordinary Magento carriers - that is the
       * whole reason choosing a branch produces a real shipping method and
       * core's validation and totals work untouched (see
       * js/model/delivery-mode.js). The price of that is that
       * `shippingService.getShippingRates()` returns them alongside
       * `شحن عادي` and `شحن اكسبريس`, and the card list rendered every one
       * it was given.
       *
       * So the الشحن segment showed four cards: the two delivery tiers plus
       * `استلام من الفرع` and `استلام من الموقف` - the same two options the
       * segments above already offer, as cards that silently switch the
       * shopper out of the segment they are looking at. Figma's delivery
       * frame (549:26262) draws two.
       *
       * Filtered through `modeForCarrier`, not against a hardcoded pair of
       * codes, so a delivery carrier a merchant adds later is included and
       * a third pickup carrier is excluded without touching this file.
       *
       * `rates` itself is left alone. It is core's, the step's own
       * `rates().length` guards read it, and a pickup rate genuinely IS an
       * available rate - it is only the CARD LIST that must not offer it.
       *
       * @return {Array}
       */
      spartrakDeliveryRates: deliveryRates,

      /**
       * ===================================================================
       * WHETHER THE `وسيلة الشحن` SECTION HAS ANYTHING TO SAY
       * ===================================================================
       * Three conditions, and the third is the reported defect.
       *
       *   isDelivery()         Figma's pickup frames (554:13119 branch,
       *                        554:13750 depot) draw no shipping-method
       *                        section at all — the location IS the method.
       *
       *   spartrakHasAddresses()
       *                        REPORTED DEFECT: a shopper with an empty
       *                        address book saw the van illustration, the
       *                        invitation to add an address (Figma 557:4898)
       *                        AND, underneath it, `وسيلة الشحن` with
       *                        `شحن عادي` and `شحن اكسبريس` priced and
       *                        selectable. Those prices are not real: with no
       *                        address selected Magento quotes against the
       *                        placeholder address it builds for such a
       *                        shopper, which carries the store's default
       *                        country and nothing else, so the carriers are
       *                        answering a question about nowhere. Offering a
       *                        method before there is an address to ship to
       *                        is offering a choice that cannot be honoured.
       *
       *   spartrakDeliveryRates().length
       *                        a merchant with no delivery carrier enabled,
       *                        or an address no carrier will quote for,
       *                        leaves the list empty while the mode is still
       *                        `delivery`.
       *
       * ONE COMPUTED, USED TWICE. The heading and the card list under it were
       * asking two different subsets of this — the heading `isDelivery() &&
       * rates.length`, the list just `isDelivery()` — which is how they came
       * to disagree. A heading exists to head something, so both now ask the
       * same question, in one place, and cannot drift apart again.
       *
       * NOT the form around them: `#co-shipping-method-form` and its
       * `setShippingInformation` submit stay mounted, because the pickup flows
       * advance the checkout through that same form.
       *
       * @return {Boolean}
       */
      spartrakShowDeliveryMethods: ko.computed(function () {
        return (
          deliveryMode.isDelivery() &&
          hasAddresses() &&
          deliveryRates().length > 0
        );
      }),

      /**
       * ===================================================================
       * A PICKUP ORDER HAS NO ADDRESS FOR CORE TO VALIDATE
       * ===================================================================
       * REPORTED DEFECT: a shopper with an empty address book who chose
       * `استلام من الفرع` or `استلام من الموقف` and pressed
       * `المتابعة الي الدفع` was answered
       * "Please specify a regionId in shipping address." — for an order
       * that has no shipping address to put a region in.
       *
       * Core's validateShippingInformation() ends in a two-way branch:
       *
       *     if (this.isFormInline)            validate the inline form
       *     else if (customer.isLoggedIn() &&
       *              option['is_region_required'] &&
       *              !quote.shippingAddress().region)
       *                                       -> the regionId error
       *
       * BOTH sides ask about an address the SHOPPER supplied, and a
       * pickup order has none by design: Figma's branch and depot frames
       * (554:13119 / 554:13750) draw a location list where the address
       * book would be, and the address is synthesised server-side from
       * the chosen location by Spartrak\PickupLocation\Plugin\Checkout\
       * ApplyPickupLocation.
       *
       * With no saved addresses the first side is unreachable —
       * shipping-address-mixin pins `isFormInline` false so this checkout
       * has exactly one address form, the pop-up — so control fell to the
       * second, where Magento's own empty quote address carries the
       * store's default country (EG, which requires a governorate) and no
       * region. The condition was true, and the step refused to advance.
       *
       * WHY THE TWO REMAINING CHECKS ARE RESTATED RATHER THAN REACHED.
       * Core's method is one block: there is no seam between "is a
       * shipping method selected", "is the guest's email valid" and the
       * address branch above. Those first two DO still apply to a pickup
       * order, so they are stated here rather than skipped — the
       * alternative was to let _super() run and make its address question
       * moot by writing a region onto the quote, which would be this
       * layer inventing address data the server is about to overwrite.
       *
       * Delivery is untouched: it returns straight to core.
       *
       * NOT CHECKED HERE: whether a location has actually been picked.
       * That rule belongs to ApplyPickupLocation, which owns it for every
       * caller including the REST API, and whose message the step already
       * renders through errorValidationMessage. A copy of it here would be
       * a second place to keep in step (CLAUDE.md section 9).
       *
       * @return {Boolean}
       */
      validateShippingInformation: function () {
        var loginFormSelector = "form[data-role=email-with-possible-login]",
          method = quote.shippingMethod();

        if (!deliveryMode.isPickup()) {
          return this._super();
        }

        if (!method || !method["method_code"] || !method["carrier_code"]) {
          this.errorValidationMessage(
            $t(
              "The shipping method is missing. Select the shipping method and try again.",
            ),
          );

          return false;
        }

        // Guest checkout is off on this store today, which is exactly
        // why this is kept: the moment a merchant turns it on, a guest
        // collecting from a branch still has to give an email.
        if (!customer.isLoggedIn()) {
          $(loginFormSelector).validation();

          if (!$(loginFormSelector + " input[name=username]").valid()) {
            $(loginFormSelector + " input[name=username]").trigger("focus");

            return false;
          }
        }

        return true;
      },
    });
  };
});
