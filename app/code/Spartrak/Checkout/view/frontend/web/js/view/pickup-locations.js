/**
 * Spartrak — the branch and depot pickers.
 *
 * Figma: branch 554:13119, depot 554:13750. Two visibly different flows over
 * one idea, which is why this is one component with two row templates rather
 * than two components: the selection, the persistence and the empty state are
 * identical, and only the row differs.
 *
 * ===========================================================================
 * THE OPERATOR CHIP IS A BADGE, NOT A FILTER
 * ===========================================================================
 * Corrected against the frame. A filter row of operator chips was drafted here
 * and removed: 554:13750 puts the chip INSIDE each depot row (the `Label`
 * instance at x=60 of "Address item" 569:14518), and draws no filter control
 * anywhere. Building one would have been inventing UI the design does not have.
 *
 * Filtering by operator is still possible, and without a new control: the
 * operator name is part of each row's search index, so typing it in the search
 * box narrows the list to that operator's depots.
 *
 * ===========================================================================
 * THE LISTS COME FROM THE SERVER, NOT FROM THIS FILE
 * ===========================================================================
 * window.checkoutConfig.spartrakPickup is published by
 * Spartrak\PickupLocation\Model\ConfigProvider, which reads the admin-managed
 * branch and depot tables. There is no fixture, no fallback list and no
 * hardcoded name anywhere in this component — an empty list renders the empty
 * state, and the carrier will not even have offered the segment (see
 * AbstractPickup::collectRates).
 *
 * ===========================================================================
 * SEARCH IS CLIENT-SIDE, DELIBERATELY
 * ===========================================================================
 * Figma 569:14542 - a 696x48 input with the loupe glyph, above the rows.
 *
 * The whole depot list is already in the page — see the config provider for
 * why it is inlined rather than fetched. Filtering it in the browser therefore
 * costs nothing and responds instantly, where an endpoint would put a round
 * trip between each keystroke and the result.
 *
 * The search normalises Arabic before comparing: أ إ آ all fold to ا, ة to ه,
 * ى to ي, and tashkeel is stripped. Without that, a shopper typing "الاسماعيليه"
 * finds nothing when the admin typed "الإسماعيلية" — the same normalisation the
 * catalogue search uses, and the reason it is written down in the skill's
 * traps table.
 */
define([
  "jquery",
  "uiComponent",
  "ko",
  "mage/translate",
  "Magento_Checkout/js/model/shipping-service",
  "Magento_Checkout/js/action/select-shipping-method",
  "Magento_Checkout/js/checkout-data",
  "Spartrak_Checkout/js/model/delivery-mode",
  "Magento_Ui/js/modal/modal",
], function (
  $,
  Component,
  ko,
  $t,
  shippingService,
  selectShippingMethodAction,
  checkoutData,
  deliveryMode,
) {
  "use strict";

  var config =
    (window.checkoutConfig && window.checkoutConfig.spartrakPickup) || {};

  /**
   * Folds the Arabic orthographic variants that shoppers and admins spell
   * differently, and drops diacritics. Latin text passes through lowercased.
   */
  function normalise(value) {
    return (
      String(value || "")
        .toLowerCase()
        // tashkeel and tatweel
        .replace(/[ً-ْـ]/g, "")
        .replace(/[آأإ]/g, "ا")
        .replace(/ة/g, "ه")
        .replace(/ى/g, "ي")
        .trim()
    );
  }

  return Component.extend({
    defaults: {
      template: "Spartrak_Checkout/pickup-locations",
    },

    initialize: function () {
      this._super();

      this.mode = deliveryMode.selectedMode;
      this.query = ko.observable("");

      this.branches = (config.branch && config.branch.locations) || [];
      this.depots = (config.depot && config.depot.locations) || [];
      this.operators = (config.depot && config.depot.operators) || [];
      this.disclaimer = (config.depot && config.depot.disclaimer) || "";

      // Precomputed once. Normalising forty depot names on every
      // keystroke is wasted work on a field a shopper types into fast.
      this.depots.forEach(function (depot) {
        depot.searchIndex = normalise(
          [depot.name, depot.address, depot.region, depot.operator].join(" "),
        );
      });

      this.isBranch = ko.computed(function () {
        return deliveryMode.selectedMode() === deliveryMode.BRANCH;
      });

      this.isDepot = ko.computed(function () {
        return deliveryMode.selectedMode() === deliveryMode.DEPOT;
      });

      this.visibleDepots = ko.computed(function () {
        var needle = normalise(this.query());

        if (needle === "") {
          return this.depots;
        }

        return this.depots.filter(function (depot) {
          return depot.searchIndex.indexOf(needle) !== -1;
        });
      }, this);

      this.hasResults = ko.computed(function () {
        return this.isBranch()
          ? this.branches.length > 0
          : this.visibleDepots().length > 0;
      }, this);

      /**
       * ===============================================================
       * THE ROWS' RADIO GROUP, AS ONE TWO-WAY VALUE
       * ===============================================================
       * The id of the location chosen IN THE CURRENT MODE, or null.
       *
       * The template binds every row's `checked` to this one computed
       * and its `checkedValue` to that row's id, which is Knockout's own
       * way of expressing a radio group: KO checks whichever row matches
       * and unchecks the rest, and writes the matched row's value back
       * here when the shopper picks one. There is no per-row click
       * handler and no second copy of "which one is selected" — see the
       * template for the defect that came of trying to say it twice.
       *
       * READ tracks `selectedLocation` and `selectedMode` through
       * currentLocationId(), so the group also clears itself when the
       * shopper switches segment: a branch id is not a depot selection.
       *
       * WRITE is the recording, and it goes through selectLocation() so
       * the matching carrier is selected at the same moment — the two
       * halves that make a pickup choice real.
       */
      this.selectedLocationId = ko.computed({
        read: function () {
          return deliveryMode.currentLocationId();
        },

        /**
         * @param {Number|String|null} locationId
         */
        write: function (locationId) {
          // KO can write an empty value while it is settling a group
          // whose model value matches no row (the mode just changed,
          // or a search hid the chosen depot). Nothing to record.
          if (
            locationId === null ||
            locationId === undefined ||
            locationId === ""
          ) {
            return;
          }

          this.selectLocation(Number(locationId));
        },
        owner: this,
      });

      this._initCustomDepot();

      return this;
    },

    /**
     * ===================================================================
     * "اضف موقف" — A DEPOT THAT IS NOT IN THE LIST
     * ===================================================================
     * Figma 1538:11272 (the button), 1538:11811 (the modal), 1540:12499
     * (the resulting row). The shopper names a depot the store does not
     * list; it becomes this order's pickup point and reaches the admin as
     * an order note. It is never added to the depot list — see
     * model/delivery-mode.js and the server side it names.
     *
     * One at a time, as drawn: once added, the row replaces the button,
     * and the row's own delete brings the button back.
     *
     * The governorate select is not in the frame. Magento requires a
     * governorate on every Egyptian address (general/region/state_required)
     * and refuses the order without one; it was added to the modal as an
     * agreed deviation, in the frame's own field style.
     */
    _initCustomDepot: function () {
      this.customDepot = deliveryMode.customDepot;
      this.regions = (config.depot && config.depot.regions) || [];
      this.customDepotId = deliveryMode.CUSTOM_DEPOT_ID;

      this.draftName = ko.observable("");
      this.draftDetails = ko.observable("");
      this.draftRegionId = ko.observable("");

      // Figma's modal has no error state, so the primary action is held
      // back until the form is complete — the disabled treatment the
      // shared modal shell already defines.
      this.canSaveDraft = ko.computed(function () {
        return (
          this.draftName().trim() !== "" &&
          this.draftDetails().trim() !== "" &&
          String(this.draftRegionId() || "") !== ""
        );
      }, this);

      this.canSaveDraft.subscribe(function (canSave) {
        if (this.modalElement) {
          $(this.modalElement)
            .closest(".modal-inner-wrap")
            .find(".spartrak-custom-depot__save")
            .prop("disabled", !canSave);
        }
      }, this);
    },

    /**
     * Turns the template's hidden form into the shared checkout modal
     * (the `spartrak-address-modal` shell — same frame family as
     * 1538:11811: 800 wide, 24 inset, bold 18 title, 32px close).
     * Magento_Ui's modal is already on this page for the address form,
     * so this costs no new download.
     *
     * @param {HTMLElement} element
     */
    initCustomDepotModal: function (element) {
      var self = this;

      this.modalElement = element;

      $(element).modal({
        type: "popup",
        responsive: true,
        modalClass: "spartrak-address-modal spartrak-custom-depot-modal",
        title: $t("Add a new depot"),
        buttons: [
          {
            // Reading-start first: in RTL the primary sits at the right,
            // as the frame draws it.
            text: $t("Add"),
            class: "action-save-address spartrak-custom-depot__save",
            click: function () {
              self.saveCustomDepot();
            },
          },
          {
            text: $t("Dismiss"),
            class: "action-hide-popup",
            click: function () {
              this.closeModal();
            },
          },
        ],
        opened: function () {
          $(element)
            .closest(".modal-inner-wrap")
            .find(".spartrak-custom-depot__save")
            .prop("disabled", !self.canSaveDraft());
        },
      });
    },

    openCustomDepot: function () {
      var current = this.customDepot();

      this.draftName(current ? current.name : "");
      this.draftDetails(current ? current.details : "");
      this.draftRegionId(current ? String(current.regionId) : "");

      if (this.modalElement) {
        $(this.modalElement).modal("openModal");
      }

      return false;
    },

    saveCustomDepot: function () {
      if (!this.canSaveDraft()) {
        return;
      }

      var regionId = String(this.draftRegionId()),
        region = this.regions.filter(function (candidate) {
          return String(candidate.id) === regionId;
        })[0];

      this.customDepot({
        name: this.draftName().trim(),
        details: this.draftDetails().trim(),
        regionId: Number(regionId),
        region: region ? region.name : "",
      });

      // The new row is the shopper's choice — Figma 1540:12040 shows it
      // selected the moment it appears.
      this.selectedLocationId(this.customDepotId);

      $(this.modalElement).modal("closeModal");
    },

    removeCustomDepot: function () {
      if (deliveryMode.isCustomDepotSelected()) {
        deliveryMode.selectedLocation(null);
      }

      this.customDepot(null);

      return false;
    },

    /**
     * True when this location is the one currently chosen.
     */
    isSelected: function (location) {
      return deliveryMode.currentLocationId() === location.id;
    },

    /**
     * Records the choice and makes sure the matching carrier is the
     * quote's selected shipping method.
     *
     * Both halves matter. Without the first the server has no location;
     * without the second core would refuse the shipping information
     * because no method is selected — and the shopper would see a generic
     * error after picking a branch, with nothing on screen suggesting why.
     *
     * Takes the ID rather than the whole location: that is all either half
     * needs, and it is what the radio group writes back.
     *
     * @param {Number} locationId
     * @return {Boolean}
     */
    selectLocation: function (locationId) {
      deliveryMode.select(deliveryMode.selectedMode(), locationId);

      var carrier =
          deliveryMode.selectedMode() === deliveryMode.BRANCH
            ? deliveryMode.branchCarrier
            : deliveryMode.depotCarrier,
        rate = shippingService
          .getShippingRates()()
          .find(function (candidate) {
            return candidate["carrier_code"] === carrier;
          });

      if (rate) {
        selectShippingMethodAction(rate);
        checkoutData.setSelectedShippingRate(
          rate["carrier_code"] + "_" + rate["method_code"],
        );
      }

      return true;
    },

    /**
     * True when the shopper has searched and matched nothing - as opposed
     * to there being no depots at all. Two different messages, because
     * "try another search" is useless advice when the list is empty.
     */
    isEmptySearch: function () {
      return this.depots.length > 0 && this.visibleDepots().length === 0;
    },
  });
});
