/**
 * Spartrak — the delivery-mode segmented control (Figma "Segements"
 * 554:13250, 720x44, three segments of 238.67).
 *
 * ===========================================================================
 * THE SEGMENTS ARE BUILT FROM LIVE RATES. THERE ARE NO INERT ONES.
 * ===========================================================================
 * A segment exists only when Magento actually returned a rate for its carrier.
 * So:
 *
 *   - a merchant who disables branch pickup loses the segment, no deploy;
 *   - a merchant who renames it in Stores > Configuration renames the segment;
 *   - a pickup carrier with no locations declines to quote at all (see
 *     Spartrak\PickupLocation\Model\Carrier\AbstractPickup), so a shopper is
 *     never offered a mode that leads to an empty list.
 *
 * The icon is the theme's, because that is presentation, and it is keyed off
 * the mode in CSS rather than here.
 *
 * ===========================================================================
 * ONE LABEL IS UI COPY, AND IT HAS TO BE
 * ===========================================================================
 * The pickup segments are named by their carrier: `استلام من الفرع` and
 * `استلام من موقف` are exactly what those two carriers are called, one carrier
 * per segment, and Figma writes them that way (554:13119 / 554:13750).
 *
 * DELIVERY is not one carrier. It is "have it brought to me", and it stands for
 * every delivery rate the store returns — two today (شحن عادي, شحن اكسبريس) and
 * whatever a merchant adds tomorrow. There is no merchant string that names the
 * GROUP, so this file used to borrow the first rate's `carrier_title`. That is
 * arbitrary the moment there are two delivery carriers, and on this store it
 * printed the brand: the English store view has no override for
 * `carriers/spartrak/title`, so the tab that Figma labels `الشحن` (551:4553)
 * read `SpareTrak`.
 *
 * So the delivery segment is a translated UI string, which is what Figma draws
 * it as. The tier underneath it is still entirely the merchant's — that is what
 * the shipping-method cards are.
 *
 * ===========================================================================
 * CHOOSING A SEGMENT SELECTS A REAL SHIPPING METHOD
 * ===========================================================================
 * Switching to "استلام من الفرع" calls core's own selectShippingMethodAction
 * with the branch carrier's rate. That keeps quote.shippingMethod() truthful,
 * lets core's own validation pass, and means the totals block recalculates
 * exactly as it would for any other method. This component adds a UI over
 * core's selection; it does not invent a parallel one.
 */
define([
    'uiComponent',
    'ko',
    'Magento_Checkout/js/model/shipping-service',
    'Magento_Checkout/js/action/select-shipping-method',
    'Magento_Checkout/js/checkout-data',
    'Magento_Checkout/js/model/quote',
    'Spartrak_Checkout/js/model/delivery-mode',
    'mage/translate'
], function (Component, ko, shippingService, selectShippingMethodAction, checkoutData, quote, deliveryMode, $t) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'Spartrak_Checkout/delivery-mode'
        },

        /** Exposed for the template's bindings. */
        selectedMode: deliveryMode.selectedMode,

        initialize: function () {
            this._super();

            /**
             * One entry per mode that has at least one rate, in the reading
             * order Figma draws: delivery, branch, depot.
             *
             * A computed rather than a one-time build: rates arrive
             * asynchronously and change whenever the address does, so a static
             * list would either be empty on first paint or stale afterwards.
             */
            this.modes = ko.computed(function () {
                var rates = shippingService.getShippingRates()(),
                    byMode = {};

                rates.forEach(function (rate) {
                    if (rate['error_message']) {
                        return;
                    }

                    var mode = deliveryMode.modeForCarrier(rate['carrier_code']);

                    // First rate wins the segment. For a PICKUP mode the label
                    // is that carrier's own name, one carrier per segment. For
                    // DELIVERY it is the design's own word for the group — see
                    // the header for why it cannot be a rate's title.
                    if (!byMode[mode]) {
                        byMode[mode] = {
                            mode: mode,
                            label: mode === deliveryMode.DELIVERY
                                ? $t('Shipping')
                                : rate['method_title'] || rate['carrier_title'],
                            rate: rate
                        };
                    }
                });

                return [deliveryMode.DELIVERY, deliveryMode.BRANCH, deliveryMode.DEPOT]
                    .map(function (mode) {
                        return byMode[mode];
                    })
                    .filter(Boolean);
            }, this);

            /**
             * A control with one option is not a control. When a merchant runs
             * delivery only, the segmented row is not drawn at all rather than
             * rendered as a single dead tab.
             */
            this.isVisible = ko.computed(function () {
                return this.modes().length > 1;
            }, this);

            /**
             * ===============================================================
             * THE SELECTED MODE HAS TO EXIST, OR THE STEP RENDERS EMPTY
             * ===============================================================
             * `selectedMode` is seeded from the quote (see
             * js/model/delivery-mode.js): a quote that carries a pickup
             * location opens on that segment, so a shopper who reloads finds
             * their own choice still made.
             *
             * Nothing checked that the seeded mode was still on offer. When it
             * is not — the merchant disabled branch pickup, the last branch was
             * removed, the carrier declined to quote for this address — the
             * step ended up in a state with no way out:
             *
             *   selectedMode()   'branch'
             *   modes()          [delivery]        <- branch returned no rate
             *   isVisible()      false             <- one mode is not a control
             *   isDelivery()     false             <- so no method cards
             *
             * i.e. `<!-- ko if: spartrakMode.isDelivery() -->` rendered empty,
             * the shipping-method heading stood over nothing, and the segmented
             * control that would have let the shopper switch back was hidden
             * because there was only one mode left to switch to.
             *
             * The reconcile runs on every rate change, because that is when the
             * set of available modes changes — a new address can withdraw a
             * carrier as easily as a config change can.
             *
             * It delegates to selectMode() rather than writing the observable
             * directly, so the fallback also picks up a real shipping method
             * exactly the way a click on the segment would, including its rule
             * about not overwriting a tier the shopper already chose.
             */
            this.modes.subscribe(this.spartrakEnsureModeIsOffered, this);
            this.spartrakEnsureModeIsOffered(this.modes());

            /**
             * ===============================================================
             * AND THE SELECTED RATE HAS TO BELONG TO THE SEGMENT ON SCREEN
             * ===============================================================
             * REPORTED DEFECT: a shopper on `الشحن` with no `وسيلة الشحن` card
             * selected pressed `المتابعة الي الدفع` and was answered
             * "برجاء اختيار مكان الاستلام قبل المتابعة" — the PICKUP message,
             * on the delivery segment, where there is no pickup location to
             * choose.
             *
             * The CTA is disabled while `quote.shippingMethod()` is empty (see
             * js/view/place-order.js), so for it to have been pressable at all
             * a method WAS selected — a pickup carrier's, while the segmented
             * control read `الشحن`. The client then validated the submission
             * against the delivery rules, which ask only that SOME method is
             * chosen, and the server rejected it as the pickup order its
             * carrier code said it was.
             *
             * The two come apart because they are restored from different
             * places. `selectedMode` is seeded from the pickup location the
             * QUOTE carries (see js/model/delivery-mode.js), while the method
             * is restored by core's own checkout-data-resolver, which reaches
             * for `checkoutData.getSelectedShippingRate()` — a localStorage
             * entry that survives the reload and that glancing at a pickup
             * segment is enough to write. No location was ever chosen, so the
             * quote carries none, so the segment says delivery while the rate
             * says branch.
             *
             * A rate whose carrier belongs to another mode is not this
             * segment's selection, so it is dropped — both from the quote and
             * from the stored entry, or core's resolver would simply put it
             * back on the next rate refresh. The shopper is then left in the
             * state the design draws for "nothing chosen yet": the CTA
             * disabled (Figma 552:11748) and no card selected, instead of a
             * live button that submits an order the server will refuse.
             *
             * ON THE METHOD, NOT ON THE MODE. `selectMode()` below already
             * ends by putting the segment's own rate on the quote, so a
             * segment change reconciles itself; what this covers is the rate
             * changing UNDER a segment that did not change, which is exactly
             * the asynchronous restore above.
             */
            quote.shippingMethod.subscribe(this.spartrakReconcileRateWithMode, this);
            this.spartrakReconcileRateWithMode(quote.shippingMethod());

            return this;
        },

        /**
         * Falls back to the first offered mode when the current one is gone.
         *
         * `modes` is built in Figma's reading order — delivery, branch, depot —
         * so the first entry is delivery whenever delivery has rates, which is
         * the mode a shopper who has lost their pickup option should land on.
         *
         * An empty list is left alone: it means rates have not arrived yet, or
         * no carrier quoted at all, and neither is a reason to change what the
         * shopper picked. The template's own `rates().length` guard covers the
         * second case.
         *
         * @param {Array} modes - the current value of this.modes()
         * @return {void}
         */
        spartrakEnsureModeIsOffered: function (modes) {
            var offered;

            if (!modes.length) {
                return;
            }

            offered = modes.map(function (entry) {
                return entry.mode;
            });

            if (offered.indexOf(deliveryMode.selectedMode()) === -1) {
                this.selectMode(modes[0]);
            }
        },

        /**
         * Drops a selected rate that belongs to a different segment.
         *
         * The reasoning is in initialize(), where this is subscribed. Two
         * outcomes, and the first is the narrow one:
         *
         *   a PICKUP segment whose location the shopper has already chosen
         *   takes its own carrier back, rather than losing a selection that is
         *   still on screen to a delivery rate core restored over it;
         *
         *   everything else clears, because there is nothing to restore — the
         *   shopper has not chosen anything in this segment yet.
         *
         * `currentLocationId()` is already scoped to the current mode and
         * answers null for delivery, so it is the whole of the first test.
         *
         * @param {Object|null} method - the new value of quote.shippingMethod()
         * @return {void}
         */
        spartrakReconcileRateWithMode: function (method) {
            var mode = deliveryMode.selectedMode(),
                entry;

            if (!method || deliveryMode.modeForCarrier(method['carrier_code']) === mode) {
                return;
            }

            entry = deliveryMode.currentLocationId()
                ? this.modes().filter(function (candidate) {
                    return candidate.mode === mode;
                })[0]
                : null;

            if (entry) {
                this.applyRate(entry.rate);

                return;
            }

            this.clearRate();
        },

        isSelected: function (mode) {
            return deliveryMode.selectedMode() === mode;
        },

        /**
         * @param {Object} entry - one item from this.modes()
         */
        selectMode: function (entry) {
            deliveryMode.selectedMode(entry.mode);

            // Delivery re-uses whichever tier the shopper already had, if any;
            // the method cards below own that choice. Selecting the first rate
            // here would silently overwrite an express selection with standard
            // every time the shopper glanced at another segment.
            if (entry.mode === deliveryMode.DELIVERY && quote.shippingMethod()) {
                var current = quote.shippingMethod();

                if (deliveryMode.modeForCarrier(current['carrier_code']) === deliveryMode.DELIVERY) {
                    return true;
                }
            }

            this.applyRate(entry.rate);

            return true;
        },

        /**
         * Hands a rate to core's own selection action.
         *
         * checkoutData is written as well so the choice survives a reload —
         * core's shipping component reads it back when it restores state, and
         * skipping it is why a selection sometimes "un-picks" itself after a
         * refresh.
         */
        applyRate: function (rate) {
            selectShippingMethodAction(rate);
            checkoutData.setSelectedShippingRate(rate['carrier_code'] + '_' + rate['method_code']);
        },

        /**
         * The mirror of applyRate: no method selected, and nothing stored that
         * would select one again.
         *
         * BOTH HALVES ARE REQUIRED. Core's own resolveShippingRates() clears
         * `quote.shippingMethod` alone when a rate goes away and leaves the
         * stored entry behind — so clearing only the quote here would be
         * undone by that same resolver on the very next rate refresh, which
         * an address change is enough to trigger.
         */
        clearRate: function () {
            selectShippingMethodAction(null);
            checkoutData.setSelectedShippingRate(null);
        }
    });
});
