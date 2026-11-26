/**
 * Spartrak — corrections to Mageplaza's layered-navigation widget.
 *
 * Three are on the price slider's drag path and change only how often, and how
 * expensively, the widget works. One is the hook that installs the RTL slider
 * geometry. The last is the only one that changes what the widget DOES: it
 * carries the shopper's chosen bounds onto the url the slider commits to, so
 * the two number fields and the three range rows stop contradicting the
 * handles — see withRangeBounds() and the getSliderUrl() override below.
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
define([
    'jquery',
    'js/spartrak-price-slider-rtl',
    'js/spartrak-slider-touch'
], function ($, applyRtlSliderGeometry, applyTouchBridge) {
    'use strict';

    var STEP_DESKTOP = 10,
        STEP_MOBILE = 1,
        // Matches the width at which the sidebar becomes the filter DRAWER
        // (components/_plp.less, and @breakpoint-header-collapse = 767px).
        // Hardcoded rather than read from CSS because it is a JS decision
        // about a JS value; if that breakpoint ever moves, this moves with it.
        MOBILE_QUERY = '(max-width: 767px)',
        COMMIT_DELAY = 200,
        // jQuery UI ships `animate: false`, so a tap on the bare track
        // teleports the handle. This is its own animation duration, in ms.
        TRACK_ANIMATE = 200;

    /**
     * The drag granularity for the current viewport.
     *
     * 10 EGP is right on a ~1000px desktop track: coarse enough that jQuery
     * UI's `newVal === currentValue` short-circuit actually fires, fine enough
     * that nobody notices the stops.
     *
     * On a ~300px phone track the same 10 EGP is a visible stair-step — the
     * handle stops following the finger, which is the reported "steps are big
     * and not smooth". At that width one pixel is already worth several pounds,
     * so 1 EGP costs nothing in redundant work and the pixel becomes the limit
     * instead of the step.
     *
     * Read per initSlider rather than once at module load: mpLayer rebuilds the
     * sliders after every AJAX filter, and the drawer means a shopper can cross
     * this breakpoint without a reload.
     *
     * @returns {Number}
     */
    function stepForViewport() {
        return window.matchMedia && window.matchMedia(MOBILE_QUERY).matches
            ? STEP_MOBILE
            : STEP_DESKTOP;
    }

    /**
     * Whether motion is wanted at all.
     *
     * CLAUDE.md section 15 — the track-tap glide is decoration, so anyone who
     * has asked for reduced motion keeps the instant jump.
     *
     * @returns {Boolean}
     */
    function prefersReducedMotion() {
        return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    }

    /**
     * Widens a slider to the catalogue's REAL price range.
     *
     * ========================================================================
     * THE HANDLES COULD NOT REACH THE CHEAPEST OR THE DEAREST PRODUCT
     * ========================================================================
     * Mageplaza sizes the widget from its own bounds
     * (Model/Layer/Filter/Price::getSliderConfig), and it reads those off a
     * collection its Fulltext\Collection caps at 1000 rows. On the live
     * category that advertised 534–19,984 for a catalogue that actually runs
     * 501–19,990 — so the slider physically could not select the products at
     * either end, and the derived "under the minimum"/"above the maximum" rows
     * reported 0 and 1 against products that plainly existed in the grid.
     *
     * The honest numbers come from Spartrak\Catalog\Block\Layer\PriceHistogram,
     * which aggregates over the whole price-unfiltered set; the template puts
     * them on the slider element as data-catalog-min / data-catalog-max.
     *
     * ONLY EVER WIDENS. If Mageplaza is fixed upstream, or a future release
     * reports a wider range than the histogram can see, the wider bound stands
     * and this becomes a no-op. Narrowing could strand a handle outside its own
     * track, which is a worse bug than the one being fixed.
     *
     * Runs before `values` are touched, so the bounds are in place when the
     * widget clamps them.
     *
     * @param {jQuery} slider
     */
    function widenSliderBounds(slider) {
        var min = parseFloat(slider.attr('data-catalog-min')),
            max = parseFloat(slider.attr('data-catalog-max'));

        // Absent attributes mean the histogram could not compute a
        // distribution; leaving Mageplaza's bounds alone is the right
        // degrade, not guessing at them.
        if (!isFinite(min) || !isFinite(max) || max <= min) {
            return;
        }

        if (min < slider.slider('option', 'min')) {
            slider.slider('option', 'min', min);
        }

        if (max > slider.slider('option', 'max')) {
            slider.slider('option', 'max', max);
        }
    }

    /**
     * Carries the shopper's chosen bounds onto the URL the slider navigates to.
     *
     * ========================================================================
     * WHY THE SLIDER HAD TO LEARN ABOUT `sp_pmin` / `sp_pmax`
     * ========================================================================
     * Dragging a handle used to leave the two number fields and the three
     * range rows describing the OLD bounds — the slider said one thing and the
     * controls beside it said another.
     *
     * The cause was a missing pair of parameters, not missing wiring. mpLayer
     * already commits on release, through getSliderUrl():
     *
     *     url.replace('from-to', from + '-' + to)
     *
     * so `price=from-to` was always set and the page always re-rendered. But
     * the three rows are NOT built from `price` — they are built from
     * `sp_pmin`/`sp_pmax`, the bounds the shopper nominated (see the long note
     * at the top of the filter template on why those are deliberately separate
     * storage). The slider never wrote them, so every reload rebuilt the rows
     * from whatever was there before.
     *
     * Adding them here is the whole fix. Because the release re-renders the
     * sidebar server-side, the fields and the rows need no client-side syncing
     * at all: `$fromValue`/`$toValue` seed the fields from `price=`, and
     * `$refPair` rebuilds the rows from `sp_*`.
     *
     * The test below — a positive low under a higher high, or clear both — is
     * the same one js/spartrak-price-range.js and the filter template already
     * apply. Deliberately identical: three places write this pair, and if they
     * disagreed the rows would flicker between two shapes depending on which
     * control was last touched.
     *
     * @param {String} url  the url mpLayer's getSliderUrl() already built
     * @param {Number} low
     * @param {Number} high
     * @returns {String}
     */
    function withRangeBounds(url, low, high) {
        var parsed;

        try {
            parsed = new URL(url, window.location.href);
        } catch (e) {
            // A relative or malformed url from a future Mageplaza release.
            // Committing the plain `price=` filter is still correct, just
            // without the row bounds, so this degrades rather than throws.
            return url;
        }

        if (low > 0 && high > low) {
            parsed.searchParams.set('sp_pmin', String(low));
            parsed.searchParams.set('sp_pmax', String(high));
        } else {
            // An unusable pair must CLEAR any stale reference points rather
            // than leave them contradicting what the shopper just chose.
            parsed.searchParams.delete('sp_pmin');
            parsed.searchParams.delete('sp_pmax');
        }

        // A new filter always starts at page 1, or a shopper on page 4 of the
        // old result set lands on an empty one.
        parsed.searchParams.delete('p');

        return parsed.toString();
    }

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
             * Stops an interrupted open/close tween stranding an inline
             * height on a filter group.
             *
             * ================================================================
             * WHY A FILTER GROUP COULD GET STUCK AT A FIXED PIXEL HEIGHT
             * ================================================================
             * mpLayer extends mage/accordion and sets `animate: 200` as its
             * OWN default (layer.js:36); neither data-mage-init in view.phtml
             * passes `animate`, so that default is what runs.
             *
             * mage/collapsible animates with jQuery's height 'show'/'hide'
             * shorthand (collapsible.js:18-19, handed to .animate() in
             * _animate). For the length of the tween jQuery writes inline
             * `height`, `overflow: hidden`, `margin` and `padding` onto the
             * pane, and removes them again only when the tween COMPLETES.
             *
             * When it does not complete — a second click mid-slide, or mpLayer
             * replacing the whole sidebar over AJAX while a pane is still
             * animating — those inline styles are left behind on the element.
             * A group then sits frozen at whatever height the tween had
             * reached, clipped by the `overflow: hidden` that came with it.
             * It reads as a CSS bug but it is an inline style attribute, which
             * is why nothing in the stylesheet could explain or override it.
             *
             * `.stop(true, true)` is the right primitive: `true` clears the
             * queue so a stale queued tween cannot fire later, and the second
             * `true` JUMPS TO THE END STATE, which is what makes jQuery run
             * its own cleanup and strip the inline styles. Plain `.stop()`
             * would freeze the pane mid-height, i.e. cause this very bug.
             *
             * The animation itself is kept. This only guarantees that every
             * tween settles on a real end state.
             *
             * @param {Object} prop  jQuery's height show/hide shorthand
             */
            _animate: function (prop) {
                if (this.content && this.content.length) {
                    this.content.stop(true, true);
                }

                return this._super(prop);
            },

            /**
             * Clears any inline geometry a PREVIOUS tween left on the panes.
             *
             * _animate above covers a tween this widget instance interrupts.
             * It cannot cover the other case: mpLayer re-renders the whole
             * sidebar over AJAX after every filter click, so a pane that was
             * mid-slide when the response landed is replaced — or re-adopted —
             * carrying jQuery's inline `height`/`overflow`/`margin`/`padding`
             * with it, with no tween left running to clean them up.
             *
             * Runs on create, which is also every re-init after an AJAX
             * replacement. Clearing a property jQuery already removed is a
             * no-op, so this costs one pass over the panes and is safe when
             * nothing was stranded.
             *
             * DELIBERATELY NOT a blanket style reset: it names only the four
             * properties the height tween writes. Anything else inline on a
             * pane came from somewhere this has no business touching.
             */
            _create: function () {
                var result = this._super();

                this.element
                    .find('[data-role="ln_content"], .filter-options-content')
                    .css({
                        height: '',
                        overflow: '',
                        'margin-top': '',
                        'margin-bottom': '',
                        'padding-top': '',
                        'padding-bottom': ''
                    });

                return result;
            },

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

                    // FIRST, because everything below reasons about the
                    // track: the step is chosen for its pixel width, and the
                    // committed values are clamped to these bounds.
                    widenSliderBounds(slider);

                    // TOUCH DRAGGING, RE-ARMED ON EVERY RENDER.
                    // touch-punch patches $.ui.mouse.prototype, and that
                    // patch is destroyed the first time anything lazily
                    // reloads `jquery-ui-modules/mouse` — the widget factory
                    // re-creates ui.slider against the fresh, unpatched base
                    // and the re-rendered slider binds mousedown only. An
                    // AJAX filter apply does exactly that, which is why the
                    // handle went dead to touch after the first commit while
                    // staying draggable with a mouse.
                    //
                    // Binding per ELEMENT here survives it, because this
                    // runs after every render and an element binding cannot
                    // be undone by a widget redefinition. Self-skipping when
                    // touch-punch is live, so the two never both fire — see
                    // js/spartrak-slider-touch.js.
                    applyTouchBridge(slider);

                    commit = slider.slider('option', 'change');

                    slider.slider('option', 'step', stepForViewport());

                    // Makes a tap on the bare track GLIDE the handle rather
                    // than teleport it. jQuery UI animates `_refreshValue`
                    // when this is set, and only then — there is no CSS
                    // transition on the path, which is why the jump could not
                    // be fixed in the stylesheet.
                    slider.slider('option', 'animate', prefersReducedMotion() ? false : TRACK_ANIMATE);

                    if (typeof commit === 'function') {
                        slider.slider('option', 'change', debounce(commit, COMMIT_DELAY));
                    }
                });

                return result;
            },

            /**
             * Adds the row bounds to the url Mageplaza built.
             *
             * Overridden HERE rather than by rewrapping the `change` callback
             * a second time, because this is the one place that already knows
             * both committed values and the url they belong to — and it is the
             * single funnel every slider commit passes through, mouse and
             * keyboard alike. Wrapping `change` again would have meant
             * re-deriving the url from the handle values by hand.
             *
             * @param {String} url
             * @param {Number} from
             * @param {Number} to
             * @returns {String}
             */
            getSliderUrl: function (url, from, to) {
                return withRangeBounds(this._super(url, from, to), from, to);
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
