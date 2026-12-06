/**
 * My Account › "حساب الأعمال" (template Spartrak_B2bStorefront::account/business.phtml).
 *
 * The page is server-rendered in its one state; this script only acts on it:
 *
 *   rejected   the document slots (inherited from js/application-form.js) and
 *              "أعد إرسال الطلب", which posts the details and reloads into the
 *              "pending again" state
 *   approved   the cancel confirmation (Figma 1605:110523), a native <dialog>
 *   cancelled  opens the one-time "اتلغى حساب الأعمال" dialog (1605:111295)
 *
 * No Knockout, no UI component; loaded only on this page.
 */
define([
    'jquery',
    'Spartrak_B2bStorefront/js/application-form'
], function ($, applicationForm) {
    'use strict';

    $.widget('spartrak.spartrakB2bAccount', applicationForm, {
        options: {
            openCancelled: false
        },

        _create: function () {
            this._state = {retryFiles: {}};
            this._bindDocuments();

            this._on(this.element, {
                'submit [data-b2b-panel="resubmit"]': this._resubmit,
                'input [data-b2b-field].is-invalid input': this._clearFieldError,
                'change [data-b2b-field].is-invalid select': this._clearFieldError,
                'click [data-b2b-cancel-open]': this._openCancel,
                'click [data-b2b-cancel-close]': this._closeCancel,
                'click [data-b2b-cancel-confirm]': this._confirmCancel,
                'click [data-b2b-cancelled-close]': this._closeCancelled
            });

            if (this.options.openCancelled) {
                this._showDialog(this.element.find('[data-b2b-cancelled-dialog]'));
            }
        },

        /**
         * The admin's note (or a previous error) on a field goes once the
         * shopper edits that field; the server re-checks on submit.
         */
        _clearFieldError: function (event) {
            this._clearErrors($(event.currentTarget).closest('[data-b2b-field]'));
        },

        _resubmit: function (event) {
            var form = $(event.currentTarget),
                data = {};

            event.preventDefault();
            this._clearErrors(form);

            form.find('[data-b2b-field] input[name], [data-b2b-field] select[name]').each(function () {
                data[this.name] = $(this).val();
            });

            this._post('resubmit', data, form, true).done(function (response) {
                window.location.assign(response.redirect);
            });
        },

        _openCancel: function () {
            this._showDialog(this.element.find('[data-b2b-cancel-dialog]'));
        },

        _closeCancel: function () {
            this._hideDialog(this.element.find('[data-b2b-cancel-dialog]'));
        },

        _confirmCancel: function (event) {
            var dialog = $(event.currentTarget).closest('dialog');

            this._clearErrors(dialog);

            this._post('cancel', {}, dialog, true).done(function (response) {
                window.location.assign(response.redirect);
            });
        },

        _closeCancelled: function () {
            this._hideDialog(this.element.find('[data-b2b-cancelled-dialog]'));
        },

        _showDialog: function (dialog) {
            var element = dialog[0];

            if (element && typeof element.showModal === 'function' && !element.open) {
                element.showModal();
            }
        },

        _hideDialog: function (dialog) {
            var element = dialog[0];

            if (element && element.open) {
                element.close();
            }
        }
    });

    return $.spartrak.spartrakB2bAccount;
});
