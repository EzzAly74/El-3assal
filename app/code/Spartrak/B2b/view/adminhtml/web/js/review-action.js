/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 *
 * Approve / Reject on the customer page.
 *
 * Both post a real form rather than following a link, because both change
 * what the customer pays: a GET would be followed by a prefetch, a crawler or
 * a pasted URL, and the admin form key only protects POSTs. The key is read
 * from window.FORM_KEY, which the admin layout sets on every page.
 *
 * Bound through data-mage-init rather than an inline onclick, so the admin
 * keeps working if the Content-Security-Policy is ever moved out of
 * report-only mode.
 */
define([
    'jquery',
    'Magento_Ui/js/modal/confirm',
    'Magento_Ui/js/modal/prompt',
    'mage/translate'
], function ($, confirm, prompt, $t) {
    'use strict';

    /**
     * @param {Object} config
     * @param {String} [reason]
     */
    function post(config, reason) {
        var form = $('<form/>', {action: config.url, method: 'post'});

        form.append($('<input/>', {type: 'hidden', name: 'form_key'}).val(window.FORM_KEY));
        form.append($('<input/>', {type: 'hidden', name: 'customer_id'}).val(config.customerId));

        if (typeof reason === 'string') {
            form.append($('<input/>', {type: 'hidden', name: 'reason'}).val(reason));
        }

        form.appendTo('body').trigger('submit');
    }

    return function (config, element) {
        $(element).on('click', function (event) {
            event.preventDefault();

            if (config.mode === 'reject') {
                prompt({
                    title: config.title,
                    content: config.message,
                    value: '',
                    validation: true,
                    validationRules: ['required-entry'],
                    attributes: {
                        placeholder: $t('Reason')
                    },
                    actions: {
                        confirm: function (reason) {
                            post(config, String(reason));
                        }
                    }
                });

                return;
            }

            confirm({
                title: config.title,
                content: config.message,
                actions: {
                    confirm: function () {
                        post(config);
                    }
                }
            });
        });
    };
});
