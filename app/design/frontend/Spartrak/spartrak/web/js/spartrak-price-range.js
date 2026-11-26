/**
 * Spartrak — the two price fields and the three derived range rows.
 *
 * ===========================================================================
 * WHY THIS IS A MODULE AND NOT AN INLINE <script>
 * ===========================================================================
 * All of this used to live in a ~300-line inline <script> at the bottom of
 * Mageplaza_LayeredNavigation/templates/layer/filter.phtml. This storefront
 * enforces a Content Security Policy that blocks inline scripts, so on a real
 * page none of it ever ran: typing a price and pressing Enter did nothing and
 * the three range rows stayed `hidden` for ever, while the slider beside them
 * kept working (its `data-mage-init` is an attribute, not a script).
 *
 * It could not be rescued with a CSP hash either. The old `cfg` object was
 * JSON-interpolated from request-dependent PHP — `applied`, `catalogMin`,
 * `catalogMax` all vary per request — so the script body differed on every
 * response and no static hash could ever match it.
 *
 * As a module the config arrives through `data-mage-init`, which is data rather
 * than code and needs no CSP entry, and this file becomes separately cacheable
 * instead of being re-sent inside every product-listing response.
 *
 * Behaviour is unchanged. The notes below are the original ones; they record
 * bugs that were expensive to find and are easy to reintroduce.
 *
 * ===========================================================================
 * WHAT IT DOES
 * ===========================================================================
 * 1. SUBMIT -> navigate to `price=low-high`. That is Magento's own parameter,
 *    the same one the slider and the three range rows write, so the fields are
 *    a third way into ONE filter.
 *
 * 2. TYPING -> rewrite the three range rows live, so "under 500" and
 *    "500 - 5000" track what is in the fields before the shopper commits.
 *    Without this the rows only catch up after a reload, which reads as the
 *    fields not working.
 *
 * THE ARABIC-INDIC DIGIT BUG. An earlier handler read the fields with
 * `value.replace(/[^\d.]/g, '')`. In JavaScript `\d` is ASCII 0-9 ONLY — it
 * does not match Arabic-Indic digits. The fields are seeded through Magento's
 * price helper, which renders those under ar_EG, so the strip returned an EMPTY
 * STRING and the form submitted nothing. Digits are normalised to ASCII first,
 * covering both the Arabic-Indic (U+0660-0669) and Extended Arabic-Indic
 * (U+06F0-06F9) blocks.
 *
 * The label patterns come from PHP rather than being rebuilt here, so Arabic
 * word order and the currency's placement stay with the translation.
 */
define([], function () {
    'use strict';

    // U+066B ARABIC DECIMAL SEPARATOR, U+066C ARABIC THOUSANDS SEPARATOR.
    // Written as escapes rather than literals so this file stays ASCII and
    // cannot be corrupted by a toolchain that guesses at its encoding.
    var ARABIC_DECIMAL = '٫',
        ARABIC_GROUP = '٬';

    /**
     * Arabic-Indic and Extended Arabic-Indic digits to ASCII.
     *
     * @param {String} text
     * @returns {String}
     */
    function toAscii(text) {
        return String(text)
            .replace(/[٠-٩]/g, function (d) {
                return d.charCodeAt(0) - 0x0660;
            })
            .replace(/[۰-۹]/g, function (d) {
                return d.charCodeAt(0) - 0x06F0;
            });
    }

    /**
     * `mage/apply/main` calls a module that exports a function as
     * `fn(config, element)`.
     *
     * @param {Object} cfg
     * @param {HTMLElement} form
     */
    return function (cfg, form) {
        var sample,
            symbol,
            symbolLeads;

        if (!form || form.getAttribute('data-spartrak-bound')) {
            return;
        }

        form.setAttribute('data-spartrak-bound', '1');

        /**
         * A field's digits, normalised.
         *
         * The Arabic decimal mark becomes a point and the group mark is dropped
         * BEFORE the catch-all strip. Letting the strip eat them turned
         * 1,000.00 written in Arabic-Indic into 100000 — a hundred times the
         * price. They are not noise: one of the two IS the decimal point.
         *
         * @param {String} role
         * @returns {String}
         */
        function read(role) {
            var field = form.querySelector('[data-role="' + role + '"]');

            if (!field) {
                return '';
            }

            return toAscii(field.value)
                .split(ARABIC_DECIMAL).join('.')
                .split(ARABIC_GROUP).join('')
                .replace(/[,\s]/g, '')
                .replace(/[^0-9.]/g, '');
        }

        /**
         * A field as a NUMBER, or null when it holds nothing usable.
         *
         * Everything downstream needs numbers, and "1000.00" and "1000" have to
         * be the same thing: the row hrefs are compared as strings against what
         * PHP wrote, and PHP writes (string)(float) — that is "1000".
         *
         * @param {String} role
         * @returns {Number|null}
         */
        function num(role) {
            var raw = read(role),
                value;

            if (raw === '') {
                return null;
            }

            value = Number(raw);

            return isFinite(value) ? value : null;
        }

        /*
         * The currency's own shape, learnt from a formatted zero rather than
         * hardcoded: everything that is not a digit or a separator is the
         * symbol, and whether it leads or trails is read off the same sample.
         * That keeps this correct for a second store view with no second code
         * path.
         */
        sample = toAscii(cfg.moneySample || '');
        symbol = sample.replace(
            new RegExp('[0-9.,' + ARABIC_DECIMAL + ARABIC_GROUP + '\\s]', 'g'),
            ''
        );
        symbolLeads = /^[^0-9]/.test(sample.trim());

        /**
         * @param {Number} value
         * @returns {String}
         */
        function money(value) {
            var n = Number(value),
                text;

            if (!isFinite(n)) {
                return String(value);
            }

            text = n.toLocaleString(document.documentElement.lang || undefined);

            if (!symbol) {
                return text;
            }

            return symbolLeads ? symbol + ' ' + text : text + ' ' + symbol;
        }

        /**
         * `refLow`/`refHigh` are the bounds the shopper typed, and they ride
         * along on every link so the rows still read 1,000 / 5,000 on the page
         * that loads. Without them the next render rebuilds the rows from the
         * APPLIED range and "under 1,000" turns into "under 0.00".
         *
         * @param {Number} from
         * @param {Number} to
         * @param {Number} refLow
         * @param {Number} refHigh
         * @returns {String}
         */
        function rangeHref(from, to, refLow, refHigh) {
            var url = new URL(window.location.href);

            url.searchParams.set(cfg.param, from + '-' + to);

            /*
             * Same test the PHP applies: a positive low under a higher high, or
             * the pair is not worth carrying. The `delete` branch matters —
             * this URL is built from the CURRENT one, so an unusable pair has to
             * clear any stale reference points rather than leave them to
             * contradict what the shopper just typed.
             */
            if (refLow > 0 && refHigh > refLow) {
                url.searchParams.set('sp_pmin', String(refLow));
                url.searchParams.set('sp_pmax', String(refHigh));
            } else {
                url.searchParams.delete('sp_pmin');
                url.searchParams.delete('sp_pmax');
            }

            // A new filter always starts at page 1, or a shopper on page 4 of
            // the old result set lands on an empty page.
            url.searchParams.delete('p');

            return url.toString();
        }

        /**
         * Fills the three rows from the current field values and SHOWS them.
         *
         * PHP renders three empty shells whenever there are no reference
         * points, so this only has to populate and unhide them.
         *
         * Scoped to the document rather than the form: the rows are siblings of
         * the form, not children of it.
         */
        function syncRows() {
            var list = document.querySelector('[data-price-ranges]'),
                rows,
                low,
                high,
                lowText,
                highText,
                labels,
                bounds;

            if (!list) {
                return;
            }

            rows = list.querySelectorAll('[data-range-index]');

            if (rows.length !== 3) {
                return;
            }

            low = num('price-from');
            high = num('price-to');

            // The same rule the PHP applies: a positive low under a higher
            // high. "Under 0" is not a range.
            if (low === null || high === null || low <= 0 || high <= low) {
                list.hidden = true;

                return;
            }

            lowText = money(low);
            highText = money(high);
            labels = [
                (cfg.under || '@').replace('@', lowText),
                lowText + ' - ' + highText,
                (cfg.above || '@').replace('@', highText)
            ];
            bounds = [
                [cfg.floor, low],
                [low, high],
                [high, cfg.ceil]
            ];

            Array.prototype.forEach.call(rows, function (row, i) {
                var label = row.querySelector('[data-range-label]'),
                    count = row.querySelector('[data-range-count]'),
                    from = bounds[i][0],
                    to = bounds[i][1],
                    chosen = from + '-' + to === cfg.applied;

                if (label) {
                    label.textContent = labels[i];
                }

                /*
                 * THE COUNT IS EMPTIED, NOT UPDATED.
                 *
                 * The pills are rendered server-side by
                 * PriceHistogram::getRangeCounts() for the bounds the page was
                 * loaded with. This function is rewriting the rows for bounds
                 * the shopper is still typing, and there is no number on the
                 * client for those — so the old one now belongs to a label
                 * that no longer exists. "تحت 600" carrying the count for
                 * "تحت 500" is a wrong answer stated confidently; blank is an
                 * honest one.
                 *
                 * They come back on the next load, which is the point at which
                 * the server can count the new bands. Deliberately not fetched
                 * live: that would be a debounced request per keystroke and a
                 * controller to serve it, for a number that is only actionable
                 * once the shopper commits anyway.
                 */
                if (count) {
                    count.textContent = '';
                }

                row.setAttribute('href', rangeHref(from, to, low, high));
                row.classList.toggle('spartrak-price-range--chosen', chosen);

                if (chosen) {
                    row.setAttribute('aria-current', 'true');
                } else {
                    row.removeAttribute('aria-current');
                }
            });

            list.hidden = false;
        }

        /**
         * ONE FIELD COMPLETES THE OTHER.
         *
         * Only a lower bound means "from here upwards", only an upper bound
         * means "up to here". Rather than leave the pair half-stated — which
         * shows no rows, because the rows need both numbers — the empty side is
         * filled in.
         *
         * On `change`, not `input`: completing the other field mid-keystroke
         * fights the shopper while they are still typing. `change` fires on blur
         * or Enter, which is the point at which they have finished with that
         * field. It never OVERWRITES a value they put there themselves.
         *
         * @param {Event} event
         */
        function autofill(event) {
            var changed = event.target,
                role = changed && changed.getAttribute
                    ? changed.getAttribute('data-role')
                    : null,
                otherRole,
                catalogMin,
                catalogMax,
                value,
                field;

            if (role !== 'price-from' && role !== 'price-to') {
                return;
            }

            if (num(role) === null) {
                return;
            }

            otherRole = role === 'price-from' ? 'price-to' : 'price-from';

            if (read(otherRole) !== '') {
                return;
            }

            /*
             * The high side falls back to the ceiling when the catalogue
             * maximum is unknown. The low side has no fallback: the only
             * candidate would be 0, and "under 0" is not a range — so on a
             * catalogue with no positive minimum the shopper types the low
             * bound themselves rather than being handed an invented one.
             */
            catalogMin = Number(cfg.catalogMin);
            catalogMax = Number(cfg.catalogMax);

            if (role === 'price-from') {
                value = isFinite(catalogMax) && catalogMax > 0
                    ? catalogMax
                    : Number(cfg.ceil);
            } else {
                value = isFinite(catalogMin) && catalogMin > 0 ? catalogMin : null;
            }

            if (value === null) {
                return;
            }

            field = form.querySelector('[data-role="' + otherRole + '"]');

            if (field) {
                field.value = value.toFixed(2);
            }
        }

        form.addEventListener('submit', function (event) {
            var low = num('price-from'),
                high = num('price-to'),
                from,
                to;

            event.preventDefault();

            if (low === null && high === null) {
                return;
            }

            /*
             * A half-filled form still applies: an open low end is the floor and
             * an open high end the ceiling. Both halves are always sent as
             * numbers — an empty one produced a TypeError.
             */
            from = low === null ? Number(cfg.floor) : low;
            to = high === null ? Number(cfg.ceil) : high;

            if (to <= from) {
                return;
            }

            window.location.assign(rangeHref(from, to, from, to));
        });

        form.addEventListener('input', syncRows);
        form.addEventListener('change', function (event) {
            autofill(event);
            syncRows();
        });

        /*
         * syncRows() is NOT called on load, deliberately. PHP has already
         * rendered the rows from the reference points; running it now would
         * immediately rebuild them from the FIELDS, which hold the applied
         * range, and undo exactly the split the two `sp_*` parameters exist to
         * create.
         */
    };
});
