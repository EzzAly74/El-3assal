/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 *
 * A display-only savings row in the cart and checkout summary: one component
 * for every `*_savings` total segment.
 *
 *   Spartrak_B2bPricing   spartrak_b2b_savings   «وفرت»           (Figma 1606:125752)
 *   Spartrak_Rfq          spartrak_rfq_savings   «خصم عرض السعر Q-1045» (Figma C1)
 *
 * Options (layout `config`):
 *   segment           the total segment code to read (required)
 *   title             the label, used unless useSegmentTitle is set
 *   useSegmentTitle   take the label from the segment — the quotation row's
 *                     title carries the request numbers, which only the
 *                     server knows
 *
 * Nothing is calculated here. The segment is absent when nothing was saved,
 * so the row is simply not drawn. The subtotal row adds every `*_savings`
 * segment back (subtotal-mixin.js), so these rows and the subtotal always
 * add up to the grand total.
 */
define([
    'Magento_Checkout/js/view/summary/abstract-total',
    'Magento_Checkout/js/model/totals'
], function (Component, totals) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'Spartrak_Checkout/summary/savings',
            segment: '',
            useSegmentTitle: false
        },

        /**
         * @return {Object|null}
         */
        getSegment: function () {
            return this.segment ? totals.getSegment(this.segment) : null;
        },

        /**
         * @return {Number} negative, or 0 when nothing was saved
         */
        getPureValue: function () {
            var segment = this.getSegment();

            return segment ? Number(segment.value) || 0 : 0;
        },

        /**
         * @return {Boolean}
         */
        isDisplayed: function () {
            return this.getPureValue() < 0;
        },

        /**
         * @return {String}
         */
        getTitle: function () {
            var segment = this.getSegment();

            return this.useSegmentTitle && segment && segment.title ? segment.title : this.title;
        },

        /**
         * @return {String}
         */
        getValue: function () {
            return this.getFormattedPrice(this.getPureValue());
        }
    });
});
