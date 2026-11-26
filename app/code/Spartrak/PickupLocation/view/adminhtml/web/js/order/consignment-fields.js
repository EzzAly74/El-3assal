/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 *
 * ===========================================================================
 * THE ASTERISKS AND THE SAVE BUTTON, WHILE THE DISPATCHER TYPES
 * ===========================================================================
 * The panel renders its initial state from PHP
 * (Block\Adminhtml\Order\View\Consignment::isDriverRequiredNow() and
 * ::isSaveBlocked()). This keeps that state true as the form is filled in,
 * and it is the whole of what it does — it decides nothing, it validates
 * nothing, and the server refuses the same states whatever happens here
 * (Controller\Adminhtml\Consignment\Save).
 *
 * TWO RULES, BOTH DECIDED IN PHP AND PASSED IN:
 *
 *   alwaysRequired   the depot's network carries with a named driver, so the
 *                    five fields are simply mandatory: Save is disabled until
 *                    every one of them has a value.
 *   otherwise        the group is ALL OR NOTHING. Empty is a complete answer
 *                    ("nobody is carrying this order") and so is full; Save is
 *                    disabled only in between, and the asterisks appear the
 *                    moment the first field is touched.
 *
 * NO LIBRARY, NO jQUERY. It is three listeners and a count on one admin
 * screen; a dependency for that would be the cost CLAUDE.md §4 asks us not to
 * pay, and `define([])` keeps it out of every other page's bundle too.
 */
define([], function () {
    'use strict';

    /**
     * Does this control hold something?
     *
     * A file input counts as filled when a file has been chosen OR when a
     * photo is already stored against the order — the field's own note says
     * "leave empty to keep the current photo", so an untouched input on an
     * order that has one is not a gap.
     *
     * @param {HTMLElement} input
     * @param {Object} config
     * @returns {Boolean}
     */
    function hasValue(input, config) {
        if (input.type === 'file') {
            return (input.files && input.files.length > 0) || config.hasStoredPhoto === true;
        }

        return String(input.value).trim() !== '';
    }

    /**
     * The `.admin__field` wrapper that carries the `_required` class, which is
     * what Magento's admin stylesheet draws the asterisk from.
     *
     * @param {HTMLElement} input
     * @returns {HTMLElement|null}
     */
    function fieldOf(input) {
        return input.closest ? input.closest('.admin__field') : null;
    }

    return function (config, element) {
        var inputs = [],
            button = element.querySelector('[data-role="spartrak-consignment-submit"]'),
            hint = element.querySelector('[data-role="spartrak-consignment-hint"]'),
            update;

        /*
         * Payment is not accepted yet: the fieldset is disabled, nothing can
         * be typed, and the button must stay disabled whatever is on screen.
         * Leaving early is also what stops this from re-enabling a button PHP
         * disabled for a reason this script knows nothing about.
         */
        if (config.locked === true || button === null) {
            return;
        }

        (config.fields || []).forEach(function (name) {
            var input = element.querySelector('[name="' + name + '"]');

            if (input !== null) {
                inputs.push(input);
            }
        });

        if (inputs.length === 0) {
            return;
        }

        update = function () {
            var filled = inputs.filter(function (input) {
                    return hasValue(input, config);
                }).length,
                /*
                 * The photo does NOT start the group — the same rule
                 * Model\ConsignmentRequirements::isStarted() states, and for
                 * the same reason: the file input cannot clear itself, so a
                 * stored photograph would hold the group open for ever and
                 * "there is no driver" could never be expressed. The typed
                 * fields say whether a driver is being recorded; the photo is
                 * then required like the rest.
                 */
                started = inputs.some(function (input) {
                    return input.name !== config.photoField && hasValue(input, config);
                }),
                complete = filled === inputs.length,
                requiredNow = config.alwaysRequired === true || started,
                blocked = config.alwaysRequired === true ? !complete : started && !complete;

            inputs.forEach(function (input) {
                var field = fieldOf(input);

                if (field !== null) {
                    field.classList.toggle('_required', requiredNow);
                }
            });

            button.disabled = blocked;

            if (hint !== null) {
                hint.style.display = blocked ? '' : 'none';
            }
        };

        inputs.forEach(function (input) {
            // `input` covers typing and paste; `change` covers the file picker
            // and anything set by another script.
            input.addEventListener('input', update);
            input.addEventListener('change', update);
        });

        // Once at start-up as well: the browser may restore values on a back
        // navigation, which fires neither event.
        update();
    };
});
