/**
 * One quotation (template Spartrak_Rfq::quote/view.phtml): opens and closes
 * the B6 «مش موافق على عرض السعر؟» and D2 «طلب تعديل السعر» native <dialog>s.
 * Their forms post normally with the form key; every other action on the
 * page is a plain POST form that needs no script.
 *
 * Plain DOM, no widget or Knockout; loaded only on this page.
 */
define([], function () {
    'use strict';

    return function (config, root) {
        root.addEventListener('click', function (event) {
            var opener = event.target.closest('[data-rfq-open]'),
                closer = event.target.closest('[data-rfq-close]'),
                dialog;

            if (opener) {
                dialog = root.querySelector('[data-rfq-dialog="' + opener.getAttribute('data-rfq-open') + '"]');

                if (dialog && typeof dialog.showModal === 'function') {
                    dialog.showModal();
                }
            } else if (closer) {
                dialog = closer.closest('dialog');

                if (dialog) {
                    dialog.close();
                }
            }
        });

        // One post per confirmation: the page reloads into the new state.
        root.addEventListener('submit', function (event) {
            var submit = event.target.querySelector('[type="submit"]');

            if (submit) {
                submit.disabled = true;
            }
        });
    };
});
