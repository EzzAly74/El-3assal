/**
 * Spartrak — corrections to Mageplaza's layered-navigation widget.
 *
 * Three are on the price slider's drag path and change only how often, and how
 * expensively, the widget works. The fourth is the hook that installs the RTL
 * slider geometry.
 *
 * ---------------------------------------------------------------------------
 * 0. THE RTL PATCH IS APPLIED FROM HERE
 * ---------------------------------------------------------------------------
 * js/spartrak-price-slider-rtl mirrors jQuery UI's direction-blind slider. It
 * used to install itself as a RequireJS mixin on `jquery/jquery-ui`, which did
 * not work on the live site; the full reasoning is in that file's header, but
 * the short version is that a mixin there can miss for two reasons this hook
 * closes — the RTL theme may not be the one assigned to the store view, and
 * `$.ui.slider` can be redefined by `jquery-ui-modules/slider` after the patch
 * lands.
 *
 * Calling it at the top of initSlider fixes both: this mixin is in the parent
 * theme, so it loads whichever theme is active, and it runs in the same tick as
 * `.slider()`, so nothing can redefine the widget in between. The patch is
 * idempotent and self-gates on each slider's computed direction, so on the
 * English store it costs one property read and changes nothing.
 *
 * ---------------------------------------------------------------------------
 * 1. STEP: 0.01 -> 10
 * ---------------------------------------------------------------------------
 * Mageplaza initialises the slider with `step: 0.01` — one piastre. Nobody
 * filters spare parts to the hundredth of a pound, and the cost is real:
 * jQuery UI's _slide short-circuits on `newVal === currentValue`, and at 0.01
 * that comparison essentially never matches, so practically every pointer move
 * runs the full value/clamp/repaint path.
 *
 * Set as an option after _super() rather than by re-implementing initSlider:
 * the rest of that method — the bounds, the selected values, the ajax url — is
 * Mageplaza's business and copying it here would be a fork to change one number.
 *
 * ---------------------------------------------------------------------------
 * 2. STOP WRITING TO AN INVISIBLE ELEMENT ON EVERY FRAME
 * ---------------------------------------------------------------------------
 * displaySliderText() runs on every `slide`. Each call does an UNCACHED
 * `.find('#ln_slider_text_<code>')` across the whole filter panel, formats two
 * currency values, and writes .html() — into an element this theme sets to
 * `display: none` (components/_plp.less, "Mageplaza's own range readout").
 *
 * Figma replaces that readout with the two labelled min/max inputs, so the work
 * has no destination. A no-op is the honest fix; caching the lookup would only
 * make a pointless write cheaper.
 *
 * If that readout is ever brought back, delete this override rather than
 * un-hiding the element — it would otherwise render permanently empty.
 *
 * ---------------------------------------------------------------------------
 * 3. DEBOUNCE THE SLIDER'S OWN COMMIT, AND ONLY THAT
 * ---------------------------------------------------------------------------
 * For a MOUSE drag the request already fires once, on release: jQuery UI guards
 * `change` behind _mouseSliding. The keyboard has no such guard. Every arrow
 * key press on a focused handle is a full AJAX round trip, and holding the key
 * turns auto-repeat into a request storm.
 *
 * The debounce is applied by REPLACING THE SLIDER'S `change` OPTION, not by
 * wrapping ajaxSubmit. ajaxSubmit is shared with every checkbox and swatch in
 * the panel, and a 200ms delay on a deliberate single click would be a
 * regression. Scoping it to the slider leaves those instant.
 */
define(['jquery', 'js/spartrak-price-slider-rtl'], function ($, applyRtlSliderGeometry) {
    'use strict';

    var STEP = 10,
        COMMIT_DELAY = 200;

    /**
     * @param {Function} fn
     * @param {Number} wait
     * @returns {Function}
     */
    function debounce(fn, wait) {
        var timer = null;

        return function () {
            var context = this,
                args = arguments;

            if (timer) {
                window.clearTimeout(timer);
            }

            timer = window.setTimeout(function () {
                timer = null;
                fn.apply(context, args);
            }, wait);
        };
    }

    return function (mpLayer) {
        if (!$.mageplaza || !$.mageplaza.layer || $.mageplaza.layer.prototype.spartrakTuned) {
            return mpLayer;
        }

        $.widget('mageplaza.layer', $.mageplaza.layer, {

            /** Re-entry guard, as in the RTL slider mixin. */
            spartrakTuned: true,

            /**
             * Mageplaza builds the sliders; this retunes them afterwards.
             */
            initSlider: function () {
                var result;

                // BEFORE _super(), which is what calls .slider(). Patching
                // after it would leave the sliders built from the unpatched
                // widget. Idempotent, so the repeat calls after each AJAX
                // filter are a property read.
                applyRtlSliderGeometry();

                result = this._super();

                this.element.find('[id^="ln_slider_"]').each(function () {
                    var slider = $(this),
                        commit;

                    // That selector also matches `#ln_slider_text_<code>` and
                    // the container; only one of the three is a widget.
                    if (!slider.data('ui-slider')) {
                        return;
                    }

                    commit = slider.slider('option', 'change');

                    slider.slider('option', 'step', STEP);

                    if (typeof commit === 'function') {
                        slider.slider('option', 'change', debounce(commit, COMMIT_DELAY));
                    }
                });

                return result;
            },

            /**
             * Deliberately empty — see note 2 in this file's header.
             */
            displaySliderText: function () {
                return undefined;
            }
        });

        // The REDEFINED constructor, not the one this mixin was handed.
        // `$.widget()` above replaced `$.mageplaza.layer` and `$.fn.layer`, so
        // the argument is now the superclass. Returning it would hand
        // mage/apply a stale reference — harmless in practice, because jQuery
        // UI's "instantiate without new" guard re-resolves the namespace at
        // call time, but only by accident.
        return $.mageplaza.layer;
    };
});
