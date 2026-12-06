/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 *
 * The admin pricing table: "Add a part" clones the empty row from its
 * <template>, "Remove" drops a row, and "Import parts from Excel" fills rows
 * from a sheet. The prices are calculated on the server — the import endpoint
 * prices each part for the requesting account (Model\Admin\SheetImport), and
 * the form's Save recalculates every line (Model\Admin\Pricing); nothing is
 * computed here.
 */
define([], function () {
    'use strict';

    var FIELDS = ['part_number', 'sku', 'name', 'qty', 'original_price', 'discount_percent'];

    return function (config, form) {
        var body = form.querySelector('[data-rfq-lines]'),
            template = form.querySelector('[data-rfq-template]'),
            panel = form.querySelector('[data-rfq-import-panel]'),
            next = body ? body.querySelectorAll('[data-rfq-line]').length : 0;

        function addRow() {
            body.insertAdjacentHTML('beforeend', template.innerHTML.replace(/__index__/g, 'n' + next));
            next += 1;

            return body.lastElementChild;
        }

        function fillRow(row, line) {
            var available = row.querySelector('[name$="[is_available]"]'),
                sku = row.querySelector('[name$="[sku]"]'),
                note;

            FIELDS.forEach(function (field) {
                var input = row.querySelector('[name$="[' + field + ']"]');

                if (input) {
                    input.value = line[field] || '';
                }
            });

            if (available) {
                available.checked = !!line.is_available;
            }

            if (line.note && sku) {
                note = document.createElement('div');
                note.className = 'admin__field-note spartrak-rfq-admin__warning';
                note.textContent = line.note;
                sku.parentNode.appendChild(note);
            }
        }

        function showStatus(status, message, warnings, isError) {
            var list;

            status.textContent = '';
            status.classList.toggle('is-error', !!isError);
            status.appendChild(document.createElement('p')).textContent = message;

            if (warnings && warnings.length) {
                list = status.appendChild(document.createElement('ul'));
                warnings.forEach(function (warning) {
                    list.appendChild(document.createElement('li')).textContent = warning;
                });
            }
        }

        function runImport(source) {
            var file = panel.querySelector('[data-rfq-sheet]'),
                status = panel.querySelector('[data-rfq-import-status]'),
                buttons = panel.querySelectorAll('[data-rfq-import]'),
                data = new FormData();

            if (source === 'upload' && (!file.files || !file.files.length)) {
                showStatus(status, panel.getAttribute('data-message-empty'), [], true);
                file.focus();

                return;
            }

            data.append('form_key', form.querySelector('[name="form_key"]').value);
            data.append('source', source);

            if (source === 'upload') {
                data.append('parts_sheet', file.files[0]);
            }

            Array.prototype.forEach.call(buttons, function (button) {
                button.disabled = true;
            });
            panel.setAttribute('aria-busy', 'true');

            fetch(panel.getAttribute('data-url'), {
                method: 'POST',
                body: data,
                credentials: 'same-origin',
                headers: {'X-Requested-With': 'XMLHttpRequest'}
            }).then(function (response) {
                return response.json();
            }).then(function (result) {
                if (!result.success) {
                    showStatus(status, result.message, [], true);

                    return;
                }

                if (panel.querySelector('[data-rfq-replace]').checked) {
                    Array.prototype.forEach.call(body.querySelectorAll('[data-rfq-line]'), function (row) {
                        row.remove();
                    });
                }

                result.lines.forEach(function (line) {
                    fillRow(addRow(), line);
                });

                file.value = '';
                showStatus(status, result.message, result.warnings, false);
            }).catch(function () {
                showStatus(status, panel.getAttribute('data-message-failed'), [], true);
            }).then(function () {
                Array.prototype.forEach.call(buttons, function (button) {
                    button.disabled = false;
                });
                panel.removeAttribute('aria-busy');
            });
        }

        form.addEventListener('click', function (event) {
            var add = event.target.closest('[data-rfq-add]'),
                remove = event.target.closest('[data-rfq-remove]'),
                importButton = event.target.closest('[data-rfq-import]');

            if (add && template && body) {
                addRow().querySelector('input').focus();
            } else if (remove) {
                remove.closest('[data-rfq-line]').remove();
            } else if (importButton && panel && template && body) {
                runImport(importButton.getAttribute('data-rfq-import'));
            }
        });
    };
});
