/**
 * The close X of a one-time alert (Figma C1 on the cart): hides the alert.
 * Nothing to tell the server: the alert's flag was consumed when it rendered.
 */
define([], function () {
    'use strict';

    return function (config, root) {
        var close = root.querySelector('[data-rfq-dismiss]');

        if (close) {
            close.addEventListener('click', function () {
                root.hidden = true;
            });
        }
    };
});
