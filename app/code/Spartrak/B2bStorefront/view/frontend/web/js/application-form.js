/**
 * What the join wizard and the business-account page share: the document
 * slots (Spartrak_B2bStorefront::application/document-slot.phtml), the JSON
 * requests and the field errors. Not mage-initialised on its own; the two
 * page widgets extend it (js/wizard.js, js/business-account.js).
 *
 * The client checks here only spare a round trip; the server re-checks
 * every one of them.
 *
 * ENVELOPE: `{success, message?, errors?, field?, reason?, redirect?}`.
 *
 * FORM KEY: read from the form_key cookie, never printed into the page.
 */
define([
    'jquery',
    'mage/translate',
    'mage/cookies'
], function ($, $t) {
    'use strict';

    $.widget('spartrak.spartrakB2bApplicationForm', {
        options: {
            maxBytes: 5242880,
            endpoints: {}
        },

        _state: null,

        /**
         * The document-slot events. A page widget calls this from its own
         * binding, inside _create().
         */
        _bindDocuments: function () {
            this._state = this._state || {};
            this._state.retryFiles = this._state.retryFiles || {};

            this._on(this.element, {
                'change [data-b2b-file]': this._onFileChosen,
                'click [data-b2b-remove]': this._removeDocument,
                'click [data-b2b-retry]': this._retryUpload,
                'dragover [data-b2b-drop]': this._onDragOver,
                'dragleave [data-b2b-drop]': this._onDragLeave,
                'drop [data-b2b-drop]': this._onDrop
            });
        },

        // ------------------------------------------------------------------
        // Step 4 — uploads
        // ------------------------------------------------------------------

        _onFileChosen: function (event) {
            var input = event.currentTarget;

            if (input.files && input.files[0]) {
                this._upload($(input).closest('[data-b2b-slot]'), input.files[0]);
            }

            // Cleared so choosing the same file again (after a failure) fires change.
            input.value = '';
        },

        _onDragOver: function (event) {
            event.preventDefault();
            $(event.currentTarget).addClass('is-dragging');
        },

        _onDragLeave: function (event) {
            $(event.currentTarget).removeClass('is-dragging');
        },

        _onDrop: function (event) {
            var files = event.originalEvent.dataTransfer && event.originalEvent.dataTransfer.files;

            event.preventDefault();
            $(event.currentTarget).removeClass('is-dragging');

            if (files && files[0]) {
                this._upload($(event.currentTarget).closest('[data-b2b-slot]'), files[0]);
            }
        },

        _retryUpload: function (event) {
            var slot = $(event.currentTarget).closest('[data-b2b-slot]'),
                file = this._state.retryFiles[slot.data('b2bSlot')];

            if (file) {
                this._upload(slot, file);
            }
        },

        /**
         * One slot's upload. The type and size checks here only spare a
         * round trip; the server sniffs the real content and enforces the
         * configured limit regardless.
         */
        _upload: function (slot, file) {
            var code = slot.data('b2bSlot'),
                body = new FormData(),
                extension = String(file.name.split('.').pop() || '').toLowerCase(),
                self = this;

            this._state.retryFiles[code] = file;
            this._clearErrors(slot);

            if (['pdf', 'jpg', 'jpeg', 'png'].indexOf(extension) < 0) {
                this._slotFailed(slot, file, $t('Only PDF, JPG or PNG files are accepted.'));

                return;
            }

            if (file.size > this.options.maxBytes) {
                this._slotFailed(slot, file, $t('The file is larger than %1 MB.')
                    .replace('%1', String(Math.round(this.options.maxBytes / 1048576))));

                return;
            }

            body.append('form_key', this._formKey());
            body.append('type_code', code);
            body.append('document', file);

            this._request('upload', body, slot, {processData: false, contentType: false})
                .done(function (response) {
                    delete self._state.retryFiles[code];
                    self._slotFilled(slot, response.document);
                })
                .fail(function (response) {
                    self._slotFailed(slot, file, (response && response.message) || $t('The file could not be uploaded. Please try again.'));
                });
        },

        _slotFilled: function (slot, documentData) {
            // A replaced file answers the admin's note on it (is-flagged).
            slot.removeClass('is-failed is-flagged').addClass('is-filled');
            slot.find('[data-b2b-chip-name]').text(documentData.name);
            slot.find('[data-b2b-chip-size]').text(documentData.size);
            slot.find('[data-b2b-chip-view]').attr('href', documentData.view_url);
            slot.find('[data-b2b-remove]').attr('data-document-id', documentData.id);
        },

        /** Figma "Error" upload state: the chip turns red, with "إعادة المحاولة". */
        _slotFailed: function (slot, file, message) {
            slot.removeClass('is-filled is-flagged').addClass('is-failed');
            slot.find('[data-b2b-chip-name]').text(file.name);
            slot.find('[data-b2b-chip-failure]').text(message);
        },

        _removeDocument: function (event) {
            var button = $(event.currentTarget),
                slot = button.closest('[data-b2b-slot]');

            this._post('remove', {document_id: button.attr('data-document-id')}, button).done(function () {
                slot.removeClass('is-filled is-failed is-flagged');
                button.attr('data-document-id', '');
            });
        },

        // ------------------------------------------------------------------
        // Requests and errors
        // ------------------------------------------------------------------

        /**
         * POST a plain object to a named endpoint.
         *
         * @param {String} endpoint
         * @param {Object} data
         * @param {jQuery} context  the element whose field errors to show
         * @param {Boolean} [keepBusy] leave the page busy on success (a navigation follows)
         * @return {jQuery.Promise} resolves with the response, rejects with the error payload
         */
        _post: function (endpoint, data, context, keepBusy) {
            return this._request(endpoint, $.extend({form_key: this._formKey()}, data), context, {}, keepBusy);
        },

        _request: function (endpoint, data, context, ajaxOptions, keepBusy) {
            var deferred = $.Deferred(),
                url = this.options.endpoints[endpoint],
                body = $('body'),
                self = this;

            if (!url) {
                return deferred.reject({}).promise();
            }

            // The project's one global loader (CLAUDE.md §10) — the same
            // processStart/processStop pair every Magento AJAX surface uses.
            body.trigger('processStart');

            $.ajax($.extend({url: url, type: 'POST', dataType: 'json', data: data}, ajaxOptions))
                .done(function (response) {
                    if (!response || response.success !== true) {
                        self._showResponseErrors(context, response || {});
                        deferred.reject(response || {});

                        return;
                    }

                    deferred.resolve(response);
                })
                .fail(function (jqXHR) {
                    var response = jqXHR.responseJSON || {
                        message: $t('Something went wrong. Please try again.')
                    };

                    self._showResponseErrors(context, response);
                    deferred.reject(response);
                })
                .always(function () {
                    // A successful submit navigates away: the loader stays up
                    // until the next page replaces this one.
                    if (deferred.state() !== 'resolved' || !keepBusy) {
                        body.trigger('processStop');
                    }
                });

            return deferred.promise();
        },

        /**
         * Place a failed response's messages: an `errors` map per field, a
         * single `field` hint, or — with neither — under the context's first
         * field so the message is never lost.
         */
        _showResponseErrors: function (context, response) {
            if (context.is('[data-b2b-slot]')) {
                // Upload failures render in the chip (_slotFailed).
                return;
            }

            if (response.errors && !$.isEmptyObject(response.errors)) {
                this._showErrors(this.element, this._mapDocumentErrors(response.errors));

                return;
            }

            if (response.message) {
                this._fieldError(
                    context.closest('form').length ? context.closest('form') : context,
                    response.field || this._firstField(context),
                    response.message
                );
            }
        },

        /** `document:<code>` from the server is rendered as `document-<code>`. */
        _mapDocumentErrors: function (errors) {
            var mapped = {};

            $.each(errors, function (key, message) {
                mapped[key.replace(/^document:/, 'document-')] = message;
            });

            return mapped;
        },

        /** The context's own error slot first (e.g. the code field), then its form's first. */
        _firstField: function (context) {
            var error = context.find('[data-b2b-error]').first();

            if (!error.length) {
                error = context.closest('form').find('[data-b2b-error]').first();
            }

            return error.length ? error.data('b2bError') : '';
        },

        _showErrors: function (scope, errors) {
            var first = null,
                self = this;

            $.each(errors, function (field, message) {
                var slot = self._fieldError(scope, field, message);

                first = first || slot;
            });

            if (first && first.length) {
                first.closest('[data-b2b-field], [data-b2b-slot]').find('input, select').first().trigger('focus');
            }
        },

        /**
         * @return {jQuery} the error element written to
         */
        _fieldError: function (scope, field, message) {
            var error = this.element.find('[data-b2b-error="' + field + '"]');

            if (!error.length) {
                error = scope.find('[data-b2b-error]').first();
            }

            error.text(message).prop('hidden', false);
            this._markInvalid(scope, field);

            return error;
        },

        _markInvalid: function (scope, field) {
            this.element.find('[data-b2b-field="' + field + '"], [data-b2b-slot="' + field.replace(/^document-/, '') + '"]')
                .addClass('is-invalid')
                .find('input, select').attr('aria-invalid', 'true');
        },

        _clearErrors: function (scope) {
            scope.find('[data-b2b-error]').text('').prop('hidden', true);
            scope.find('.is-invalid').addBack('.is-invalid').removeClass('is-invalid')
                .find('[aria-invalid]').removeAttr('aria-invalid');
        },

        _formKey: function () {
            return $.mage.cookies.get('form_key') || '';
        }
    });

    return $.spartrak.spartrakB2bApplicationForm;
});
