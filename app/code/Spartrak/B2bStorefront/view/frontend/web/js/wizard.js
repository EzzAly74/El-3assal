/**
 * The B2B join wizard (template Spartrak_B2bStorefront::join/wizard.phtml).
 *
 * WHAT THIS SCRIPT DOES NOT DO
 * ============================
 * It renders nothing. Every step, every field for both account types, every
 * document slot and both terms texts are already in the server-rendered page.
 * The script switches which step is visible, sets `data-b2b-type` on the root
 * (the stylesheet shows that type's fields and requirement markers from the
 * slot attributes alone) and talks to the endpoints. It decides no rule: the
 * client checks below only spare a round trip, and the server re-checks
 * every one of them.
 *
 * ENVELOPE: every endpoint answers `{success, message?, errors?, field?,
 * reason?}` — Spartrak_CustomerAuth's shape for Step 2, and
 * Spartrak_B2bStorefront's for the rest, which adds an `errors` map.
 *
 * FORM KEY: read from the form_key cookie, never printed into the page, and
 * replaced by the fresh one account creation returns (it regenerates the
 * session) — exactly as spartrak-auth.js does.
 *
 * The document slots, the requests and the field errors are inherited from
 * js/application-form.js, which the business-account page shares.
 */
define([
    'jquery',
    'mage/translate',
    'Magento_Customer/js/customer-data',
    'Spartrak_CustomerAuth/js/phone/egyptian-mobile',
    'Spartrak_B2bStorefront/js/application-form'
], function ($, $t, customerData, egyptianMobile, applicationForm) {
    'use strict';

    $.widget('spartrak.spartrakB2bWizard', applicationForm, {
        options: {
            signedIn: false,
            initialStep: 'type',
            accountType: 'company',
            maxBytes: 5242880,
            codeLength: 4,
            resendSeconds: 45,
            signupPurpose: 'signup',
            endpoints: {}
        },

        _create: function () {
            this._order = this.element.find('[data-b2b-marker]').map(function () {
                return $(this).data('b2bMarker');
            }).get();
            this._state = {
                phone: '',
                token: '',
                accountCreated: this.options.signedIn,
                timer: null,
                retryFiles: {}
            };

            this._setType(this.options.accountType);
            this._show(this.options.initialStep, false);
            this._bind();
            this._bindDocuments();
        },

        _bind: function () {
            var el = this.element;

            this._on(el, {
                'change [data-b2b-type-input]': function (event) {
                    this._setType(event.currentTarget.value);
                },
                'submit [data-b2b-panel="type"]': this._submitType,
                'submit [data-b2b-panel="login"]': this._submitLogin,
                'submit [data-b2b-panel="details"]': this._submitDetails,
                'submit [data-b2b-panel="documents"]': this._submitApplication,
                'click [data-b2b-prev]': this._previous,
                'click [data-b2b-back]': this._back,
                'click [data-b2b-send-code]': this._sendCode,
                'input #spartrak-b2b-code': this._onCodeInput,
                'click [data-b2b-reveal]': this._toggleReveal,
                'click [data-b2b-terms-open]': this._openTerms,
                'click [data-b2b-terms-accept]': this._acceptTerms,
                'click [data-b2b-terms-close]': this._closeTerms
            });
        },

        // ------------------------------------------------------------------
        // Steps
        // ------------------------------------------------------------------

        /**
         * @param {String} step
         * @param {Boolean} focus move focus to the step heading (not on load,
         *        where it would steal the page's natural start)
         */
        _show: function (step, focus) {
            var el = this.element,
                index = this._order.indexOf(step),
                panel;

            if (index < 0) {
                step = this._order[0];
                index = 0;
            }

            this._step = step;
            el.attr('data-b2b-step', step);
            el.find('[data-b2b-panel]').prop('hidden', true);
            panel = el.find('[data-b2b-panel="' + step + '"]').prop('hidden', false);

            el.find('[data-b2b-marker]').each(function (position) {
                $(this)
                    .toggleClass('is-done', position < index)
                    .toggleClass('is-current', position === index)
                    .attr('aria-current', position === index ? 'step' : null);
            });

            if (step === 'login') {
                this._applyLock();
            }

            if (focus) {
                panel.find('.spartrak-b2b__title').trigger('focus');
                window.scrollTo(0, 0);
            }
        },

        _next: function () {
            var index = this._order.indexOf(this._step);

            this._show(this._order[Math.min(index + 1, this._order.length - 1)], true);
        },

        _previous: function () {
            var index = this._order.indexOf(this._step);

            this._show(this._order[Math.max(index - 1, 0)], true);
        },

        /** The stepper's "الرجوع": the previous step, or the previous page from the first. */
        _back: function () {
            if (this._order.indexOf(this._step) > 0) {
                this._previous();
            } else {
                window.history.back();
            }
        },

        _setType: function (type) {
            var attribute;

            this._type = type === 'distributor' ? 'distributor' : 'company';
            this.element.attr('data-b2b-type', this._type);

            // Labels follow the type through CSS (data-b2b-for); a placeholder
            // is an attribute, so the admin's per-type text is swapped here.
            attribute = 'data-b2b-placeholder-' + this._type;
            this.element.find('[' + attribute + ']').each(function () {
                this.setAttribute('placeholder', this.getAttribute(attribute) || '');
            });
        },

        // ------------------------------------------------------------------
        // Step 1
        // ------------------------------------------------------------------

        _submitType: function (event) {
            event.preventDefault();

            // A guest has no account yet: the type travels with Step 2's
            // account creation. Anyone with an account — signed in on arrival,
            // or created in Step 2 and now back here — saves it to the draft.
            if (!this.options.signedIn && !this._state.accountCreated) {
                this._next();

                return;
            }

            this._post('type', {account_type: this._type}, $(event.currentTarget)).done(this._next.bind(this));
        },

        // ------------------------------------------------------------------
        // Step 2
        // ------------------------------------------------------------------

        _sendCode: function (event) {
            var form = this.element.find('[data-b2b-panel="login"]'),
                phone = String(form.find('[data-b2b-phone]').val() || '').trim(),
                button = $(event.currentTarget),
                self = this;

            this._clearErrors(form);
            this.element.find('[data-b2b-existing]').prop('hidden', true);

            if (!phone || !egyptianMobile.isValid(phone)) {
                this._fieldError(form, 'phone', phone ? egyptianMobile.message() : $t('Please enter your mobile number.'));

                return;
            }

            this._post('otpSend', {phone: phone, purpose: this.options.signupPurpose}, button)
                .done(function (response) {
                    self._state.phone = phone;
                    self._state.token = '';
                    form.find('[data-b2b-otp]').prop('hidden', false);
                    form.find('#spartrak-b2b-code').val('').trigger('focus');
                    self._countdown(parseInt(response.resend_in, 10) || self.options.resendSeconds);
                })
                .fail(function (response) {
                    if (response && response.reason === 'phone_registered') {
                        self.element.find('[data-b2b-existing]').prop('hidden', false);
                        self._markInvalid(form, 'phone');
                    }
                });
        },

        /**
         * Resend countdown in the hint ("… تقدر تبعته تاني بعد 00:45"). The
         * server's `resend_in` is authoritative; this only tells the shopper.
         */
        _countdown: function (seconds) {
            var form = this.element.find('[data-b2b-panel="login"]'),
                button = form.find('[data-b2b-send-code]'),
                hint = form.find('[data-b2b-otp-hint]'),
                phone = this._state.phone,
                remaining = seconds,
                render = function () {
                    var mm = String(Math.floor(remaining / 60)).padStart(2, '0'),
                        ss = String(remaining % 60).padStart(2, '0');

                    hint.text(
                        String(remaining > 0 ? hint.data('textWait') : hint.data('textReady'))
                            .replace('{phone}', phone)
                            .replace('{time}', mm + ':' + ss)
                    );
                };

            window.clearInterval(this._state.timer);
            button.prop('disabled', true).text(button.data('labelResend'));
            render();

            this._state.timer = window.setInterval(function () {
                remaining -= 1;
                render();

                if (remaining <= 0) {
                    window.clearInterval(this._state.timer);
                    button.prop('disabled', false);
                }
            }.bind(this), 1000);
        },

        /** Verify as soon as the code is complete — Figma has no separate verify button. */
        _onCodeInput: function (event) {
            var input = $(event.currentTarget),
                code = String(input.val() || '').replace(/\D/g, ''),
                form = input.closest('form'),
                self = this;

            input.val(code);

            if (code.length !== this.options.codeLength || !this._state.phone) {
                return;
            }

            this._clearErrors(form);
            this._post('otpVerify', {
                phone: this._state.phone,
                purpose: this.options.signupPurpose,
                code: code
            }, form.find('[data-b2b-field="code"]')).done(function (response) {
                self._state.token = response.verification_token || '';
                window.clearInterval(self._state.timer);
                form.find('[data-b2b-otp]').prop('hidden', true);
                form.find('[data-b2b-send-code]').prop('hidden', true);
                form.find('[data-b2b-phone]').prop('readonly', true);
                form.find('[data-b2b-verified]').prop('hidden', false);
            });
        },

        _submitLogin: function (event) {
            var form = $(event.currentTarget),
                self = this,
                errors = {},
                password = String(form.find('[name="password"]').val() || ''),
                confirmation = String(form.find('[name="password_confirmation"]').val() || '');

            event.preventDefault();

            // Back from Step 3 with the account made (Figma 2g): nothing to send.
            if (this._state.accountCreated) {
                this._next();

                return;
            }

            this._clearErrors(form);

            if (!this._state.token) {
                errors.phone = $t('Please verify your mobile number first.');
            }

            if (!String(form.find('[name="firstname"]').val() || '').trim()) {
                errors.firstname = $t('Please enter your first name.');
            }

            if (!String(form.find('[name="lastname"]').val() || '').trim()) {
                errors.lastname = $t('Please enter your last name.');
            }

            // Figma 2f shows both password messages at once, so both are checked.
            if (password.length < 8) {
                errors.password = $t('The password must be at least 8 letters or numbers.');
            }

            if (password !== confirmation) {
                errors.password_confirmation = $t('The passwords do not match.');
            }

            if (!$.isEmptyObject(errors)) {
                this._showErrors(form, errors);

                return;
            }

            this._post('createAccount', {
                phone: this._state.phone,
                verification_token: this._state.token,
                firstname: form.find('[name="firstname"]').val(),
                lastname: form.find('[name="lastname"]').val(),
                password: password,
                password_confirmation: confirmation,
                account_type: this._type
            }, form).done(function (response) {
                if (response.form_key) {
                    $.mage.cookies.set('form_key', response.form_key);
                }

                // The bearer token is spent; drop it from memory.
                self._state.token = '';
                self._state.accountCreated = true;
                customerData.reload(['customer'], true);
                self._next();
            });
        },

        /**
         * Figma 2g: once the account exists, Step 2 is read-only, with the
         * "حسابك اتعمل خلاص" note, and the type can no longer be re-sent here.
         */
        _applyLock: function () {
            var form = this.element.find('[data-b2b-panel="login"]');

            if (!this._state.accountCreated || !form.length) {
                return;
            }

            form.addClass('is-locked');
            form.find('[data-b2b-created-note]').prop('hidden', false);
            form.find('input').prop('disabled', true);
            form.find('[data-b2b-send-code], [data-b2b-reveal], [data-b2b-otp]').prop('hidden', true);
        },

        _toggleReveal: function (event) {
            var button = $(event.currentTarget),
                input = this.element.find('#' + button.attr('aria-controls')),
                reveal = input.attr('type') === 'password';

            input.attr('type', reveal ? 'text' : 'password');
            button.attr('aria-pressed', String(reveal))
                .attr('aria-label', reveal ? $t('Hide password') : $t('Show password'));
        },

        // ------------------------------------------------------------------
        // Step 3
        // ------------------------------------------------------------------

        _submitDetails: function (event) {
            var form = $(event.currentTarget),
                data = {};

            event.preventDefault();
            this._clearErrors(form);

            // Only the fields shown for the chosen type are sent; the server
            // clears the rest itself.
            form.find('input[name], select[name]').each(function () {
                if ($(this).is(':visible')) {
                    data[this.name] = $(this).val();
                }
            });

            this._post('details', data, form).done(this._next.bind(this));
        },

        // ------------------------------------------------------------------
        // Step 4 — terms and submit
        // ------------------------------------------------------------------

        _openTerms: function () {
            var dialog = this.element.find('[data-b2b-terms-dialog]')[0];

            if (dialog && typeof dialog.showModal === 'function') {
                dialog.showModal();
            }
        },

        _acceptTerms: function () {
            this.element.find('[data-b2b-terms]').prop('checked', true);
            this._clearErrors(this.element.find('[data-b2b-field="terms"]'));
            this._closeTerms();
        },

        _closeTerms: function () {
            var dialog = this.element.find('[data-b2b-terms-dialog]')[0];

            if (dialog && dialog.open) {
                dialog.close();
            }
        },

        _submitApplication: function (event) {
            var form = $(event.currentTarget),
                self = this;

            event.preventDefault();
            this._clearErrors(form);

            this._post('submit', {
                terms_accepted: form.find('[data-b2b-terms]').is(':checked') ? '1' : '0'
            }, form, true).done(function (response) {
                window.location.assign(response.redirect);
            }).fail(function (response) {
                var errors = (response && response.errors) || {},
                    detailsFailed = Object.keys(errors).some(function (key) {
                        return key !== 'terms' && key.indexOf('document:') !== 0;
                    });

                // A detail the admin made required since Step 3 was saved:
                // send the shopper back to the step that can fix it.
                if (detailsFailed) {
                    self._show('details', true);
                    self._showErrors(self.element.find('[data-b2b-panel="details"]'), errors);
                }
            });
        }
    });

    return $.spartrak.spartrakB2bWizard;
});
