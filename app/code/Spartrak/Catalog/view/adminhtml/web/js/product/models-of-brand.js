/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 *
 * ===========================================================================
 * THE PRODUCT FORM'S MODEL PICKER, NARROWED TO THE CHOSEN BRAND
 * ===========================================================================
 * `model` is a multiselect — one spare part fits several machines — and the
 * models it may carry are the ones linked to the product's brand
 * (Spartrak_Catalog's Api\BrandModelLinksInterface, table
 * spartrak_brand_model). This shows the admin only those, instead of letting
 * them pick from thousands and meet a refusal on save.
 *
 * IT ENFORCES NOTHING. Observer\ValidateBrandModelPair refuses a bad pair when
 * the product is saved, and the product sheet's own ProductRowValidator
 * refuses one on import. This is the same rule said earlier, where it costs
 * the admin nothing — a picker is not a validator.
 *
 * ===========================================================================
 * THE RULE, VERBATIM FROM THE INTERFACE
 * ===========================================================================
 *   - a model linked to brands may only be paired with those brands;
 *   - a model linked to NO brand is unconstrained — it stays on offer,
 *     which is what lets the relation be filled in gradually;
 *   - no brand chosen constrains nothing, so the whole list shows.
 *
 * And one rule of this component's own:
 *
 *   - A MODEL THE PRODUCT ALREADY CARRIES IS NEVER HIDDEN. Removing a
 *     selected option from the list removes it from the form, and the next
 *     save would silently drop a model from the product — on exactly the
 *     legacy rows whose pair predates the links. The observer has the same
 *     shape: it checks a pair only when somebody changes it.
 *
 * ===========================================================================
 * WHY NOT Magento_Ui's OWN `filterBy`
 * ===========================================================================
 * Magento_Ui/js/form/element/select.js filters with
 * `item[field] === value` — one option, one scalar. A model belongs to many
 * brands ("80" is Fiat, Russia and Zetor), and an option cannot carry three
 * values in one property. Everything else about the stock multiselect is kept.
 */
define([
    'underscore',
    'Magento_Ui/js/form/element/multiselect'
], function (_, Multiselect) {
    'use strict';

    return Multiselect.extend({
        defaults: {
            /** brand option id => its model option ids. Set by the PHP modifier. */
            brandLinks: {},

            /** The models that belong to at least one brand. Set by the PHP modifier. */
            constrainedModels: [],

            /**
             * Calls applyBrand() with the Brand field's value — immediately on
             * set-up and on every change after it. `imports` invokes a
             * property that is a FUNCTION rather than overwriting it
             * (mage/utils/objects.js, setNested), which is the same mechanism
             * the stock select uses for its own `filterBy`.
             */
            imports: {
                applyBrand: '${ $.provider }:data.product.brand'
            }
        },

        /**
         * @inheritdoc
         */
        initObservable: function () {
            this._super();

            // Built once: the lookups below run on every brand change, and the
            // constrained list is as long as the relation is.
            this.constrainedIndex = _.indexBy(_.map(this.constrainedModels, String));

            return this;
        },

        /**
         * @inheritdoc
         */
        initialize: function () {
            this._super();

            /*
             * An import only fires when the target HAS a value — notEmpty() in
             * Magento_Ui's links.js — so a product with no brand yet never
             * reaches applyBrand() and would keep the unfiltered list. Which
             * is the correct list for that case, but it has to be the list
             * this component put there, or the first brand chosen and then
             * cleared would leave the previous brand's filter in place.
             */
            if (!this.brandApplied) {
                this.applyBrand('');
            }

            return this;
        },

        /**
         * Show the models these brands may carry.
         *
         * `brand` is a multiselect too since
         * Setup\Patch\Data\AllowManyBrandsPerProduct — one part fits several
         * makes — so this arrives as an array, or as "12,13" from the stored
         * value, or as a bare id, or as nothing. Every one of those shapes is
         * real and they all reach here, which is why the parsing is written
         * out rather than assumed.
         *
         * THE UNION, not the intersection: a model belonging to ONE of the
         * product's brands is legal, exactly as
         * Api\BrandModelLinksInterface::rejectedModels() has it. Intersecting
         * would hide every model as soon as a second brand was added.
         *
         * @param {String|Number|Array|null} brandValue
         */
        applyBrand: function (brandValue) {
            var brands = this.toIds(brandValue),
                allowed = {},
                selected;

            this.brandApplied = true;

            if (brands.length === 0) {
                // No brand constrains nothing — the interface's own rule.
                this.setOptions(this.initialOptions);

                return;
            }

            brands.forEach(function (brand) {
                (this.brandLinks[brand] || []).forEach(function (modelId) {
                    allowed[String(modelId)] = true;
                }, this);
            }, this);

            selected = _.indexBy(_.map(this.value() || [], String));

            this.setOptions(_.filter(this.initialOptions, function (option) {
                var value = String(option.value);

                // `_.has`, not `index[value]`: a plain object answers
                // truthily for `constructor`, `toString` and the rest of the
                // prototype. Option ids are numbers today, and a lookup that
                // is only correct while that holds is not correct.
                return !_.has(this.constrainedIndex, value)
                    || _.has(allowed, value)
                    || _.has(selected, value);
            }, this));
        },

        /**
         * The option ids in whatever shape the Brand field hands over.
         *
         * The PHP twin of this is Model\BrandModel\ModelValues::toIds(), and
         * for the same reason: a multiselect reaches its readers as an array
         * (the form), as "12,13" (the stored value) or as nothing, and a
         * reader that assumes one of them is correct until the day it meets
         * another.
         *
         * @param {String|Number|Array|null} value
         * @returns {Array} ids as strings
         */
        toIds: function (value) {
            var parts;

            if (value === null || typeof value === 'undefined' || value === '') {
                return [];
            }

            parts = _.isArray(value) ? value : String(value).split(',');

            return _.filter(_.map(parts, function (part) {
                return _.isArray(part) || _.isObject(part) ? '' : String(part).trim();
            }), function (id) {
                return id !== '' && id !== '0';
            });
        }
    });
});
