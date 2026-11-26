/**
 * Spartrak — "show more" for a long filter option list.
 *
 * WHAT IT IS FOR. Once the catalogue gained enough attributes, a single filter
 * group could carry dozens of values, and a few of those made the sidebar taller
 * than the product grid — which then drove the whole page height. The template
 * renders everything past the eighth option with an overflow class; this reveals
 * them.
 *
 * ===========================================================================
 * THE NO-JAVASCRIPT CONTRACT IS IN THE MARKUP, NOT HERE
 * ===========================================================================
 * The button is rendered `hidden` and this module removes that attribute. So
 * with the script absent — blocked, failed, still loading — the button never
 * appears, and components/_plp.less keeps the overflow rows VISIBLE for exactly
 * that case. The group degrades to the plain full list it was before, which is
 * long but complete.
 *
 * Getting that the wrong way round is the trap: if the rows were hidden by
 * default and revealed by script, a failure would leave options that exist in
 * the DOM, are counted in the group, and cannot be reached.
 *
 * ===========================================================================
 * STATE LIVES ON THE BUTTON
 * ===========================================================================
 * `aria-expanded` IS the state — not a separate flag — so the accessible state
 * and the visual one cannot drift apart. The list's class is derived from it.
 *
 * The server may render `aria-expanded="true"` already: the template expands a
 * group when an ACTIVE filter sits past the cut-off, so a shopper never has a
 * selection applied that they cannot see. This reads that starting state rather
 * than assuming collapsed.
 *
 * ===========================================================================
 * SURVIVING THE AJAX LAYER
 * ===========================================================================
 * Mageplaza's AJAX filtering replaces the whole sidebar and then re-runs
 * `mage.apply()`, which re-initialises every `data-mage-init` in the new DOM.
 * Because this is wired per BUTTON and holds no reference to anything outside
 * its own group, a replaced sidebar simply gets fresh instances; there is
 * nothing to tear down and no listener left pointing at a detached node.
 */
define([], function () {
    'use strict';

    var LIST_SELECTOR = '[data-filter-list]',
        EXPANDED_CLASS = 'spartrak-filter-list--expanded';

    /**
     * The option list this button belongs to.
     *
     * The button is rendered as the list's next sibling, so the lookup is a
     * local one — no id, and no document-wide query that could match another
     * group's list on a sidebar with a dozen of them.
     *
     * @param {HTMLElement} button
     * @returns {HTMLElement|null}
     */
    function findList(button) {
        var node = button.previousElementSibling;

        while (node) {
            if (node.matches && node.matches(LIST_SELECTOR)) {
                return node;
            }

            node = node.previousElementSibling;
        }

        return null;
    }

    /**
     * `mage/apply/main` calls a module that exports a function as
     * `fn(config, element)`.
     *
     * @param {Object} config
     * @param {HTMLElement} button
     */
    return function (config, button) {
        var list = button && findList(button),
            labelEl = button && button.querySelector('.spartrak-filter-more__label'),
            labelMore = button && button.getAttribute('data-label-more'),
            labelLess = button && button.getAttribute('data-label-less');

        // No list means the markup changed underneath this. Leaving the button
        // hidden is the safe outcome: a visible toggle wired to nothing would
        // be a control that does not work.
        if (!list) {
            return;
        }

        /**
         * @param {Boolean} expanded
         */
        function apply(expanded) {
            button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
            list.classList.toggle(EXPANDED_CLASS, expanded);

            if (labelEl) {
                labelEl.textContent = expanded ? labelLess : labelMore;
            }
        }

        // Adopt whatever the server decided, rather than assuming collapsed —
        // see the note on auto-expansion above.
        apply(button.getAttribute('aria-expanded') === 'true');

        // Only now is the control real, so only now is it shown.
        button.hidden = false;

        button.addEventListener('click', function () {
            apply(button.getAttribute('aria-expanded') !== 'true');
        });
    };
});
