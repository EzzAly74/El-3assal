/**
 * «طلب عرض سعر» (template Spartrak_Rfq::request/form.phtml).
 *
 * The form posts normally; this only draws the dropzone states of Figma
 * A1 (empty), A2 (Excel chosen) and A2·e (wrong type; the size case uses the
 * same look), enables «ابعت الطلب» once an acceptable file is chosen, and
 * opens the one-time A3 «تم إرسال طلبك» dialog after a send. The server
 * checks the file again (Model\File\UploadValidator) either way.
 *
 * Plain DOM, no widget or Knockout; loaded only on this page.
 */
define([], function () {
    'use strict';

    /**
     * @param {String} template a «%1 …» phrase
     * @param {String|Number} value
     * @return {String}
     */
    function fill(template, value) {
        return String(template).replace('%1', String(value));
    }

    return function (config, root) {
        var form = root.querySelector('[data-rfq-form]'),
            drop = root.querySelector('[data-rfq-drop]'),
            input = root.querySelector('[data-rfq-input]'),
            name = root.querySelector('[data-rfq-name]'),
            meta = root.querySelector('[data-rfq-meta]'),
            button = root.querySelector('[data-rfq-button]'),
            error = root.querySelector('[data-rfq-error]'),
            errorText = root.querySelector('[data-rfq-error-text]'),
            submit = root.querySelector('[data-rfq-submit]'),
            sent = root.querySelector('[data-rfq-sent]'),
            emptyName = name ? name.textContent : '',
            extensions = (config.extensions || []).map(function (ext) {
                return String(ext).toLowerCase();
            });

        if (!form || !drop || !input) {
            return;
        }

        /**
         * @param {String} state empty|chosen|error
         * @param {Object} file
         * @param {String} problem type|size
         */
        function render(state, file, problem) {
            var isError = state === 'error';

            drop.setAttribute('data-state', state);
            name.textContent = file ? file.name : emptyName;
            button.textContent = button.getAttribute('data-' + state);
            error.hidden = !isError;
            input.setAttribute('aria-invalid', isError ? 'true' : 'false');
            submit.disabled = state !== 'chosen';

            if (state === 'chosen') {
                meta.textContent = fill(error.getAttribute('data-done'), Math.max(1, Math.ceil(file.size / 1024)));
            } else if (isError) {
                meta.textContent = error.getAttribute(problem === 'size' ? 'data-big' : 'data-wrong');
                errorText.textContent = error.getAttribute('data-' + problem);
            } else {
                meta.textContent = meta.getAttribute('data-default');
            }
        }

        function check() {
            var file = input.files && input.files[0],
                dot,
                ext;

            if (!file) {
                render('empty');

                return;
            }

            dot = file.name.lastIndexOf('.');
            ext = dot === -1 ? '' : file.name.slice(dot + 1).toLowerCase();

            if (extensions.indexOf(ext) === -1) {
                render('error', file, 'type');
            } else if (config.maxBytes && file.size > config.maxBytes) {
                render('error', file, 'size');
            } else {
                render('chosen', file);
            }
        }

        input.addEventListener('change', check);

        drop.addEventListener('dragover', function (event) {
            event.preventDefault();
            drop.classList.add('is-dragging');
        });

        drop.addEventListener('dragleave', function () {
            drop.classList.remove('is-dragging');
        });

        drop.addEventListener('drop', function (event) {
            event.preventDefault();
            drop.classList.remove('is-dragging');

            if (event.dataTransfer && event.dataTransfer.files.length) {
                input.files = event.dataTransfer.files;
                check();
            }
        });

        form.addEventListener('submit', function (event) {
            if (submit.disabled) {
                event.preventDefault();

                return;
            }

            // One send per click: the page reloads into the A3 dialog.
            submit.disabled = true;
        });

        // A file kept by the browser on back/forward.
        check();

        if (config.openSent && sent && typeof sent.showModal === 'function') {
            sent.showModal();
        }
    };
});
