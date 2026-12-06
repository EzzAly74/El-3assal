/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 *
 * The admin pricing table: "Add a part" clones the empty row from its
 * <template>, "Remove" drops a row. The prices are calculated on the server
 * when the form is saved (Model\Admin\Pricing); nothing is computed here.
 */
define([], function () {
    'use strict';

    return function (config, form) {
        var body = form.querySelector('[data-rfq-lines]'),
            template = form.querySelector('[data-rfq-template]'),
            next = body ? body.querySelectorAll('[data-rfq-line]').length : 0;

        form.addEventListener('click', function (event) {
            var add = event.target.closest('[data-rfq-add]'),
                remove = event.target.closest('[data-rfq-remove]'),
                html;

            if (add && template && body) {
                html = template.innerHTML.replace(/__index__/g, 'n' + next);
                next += 1;
                body.insertAdjacentHTML('beforeend', html);
                body.lastElementChild.querySelector('input').focus();
            } else if (remove) {
                remove.closest('[data-rfq-line]').remove();
            }
        });
    };
});
