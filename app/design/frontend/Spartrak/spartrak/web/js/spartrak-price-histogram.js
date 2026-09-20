/**
 * Spartrak — live in-range highlight for the price histogram.
 *
 * WHAT WAS ALREADY RIGHT. The two fills are not new. The template has always
 * emitted `spartrak-price-histogram__bar--muted` on bars outside the selected
 * range, and components/_plp.less has always painted that class bg/field
 * against action/primary. Both come straight from Figma 569:14169.
 *
 * WHAT WAS WRONG. The decision was made in PHP, from the COMMITTED url
 * parameter (Block\Layer\PriceHistogram, `inRange`). So the bars were correct
 * for the applied filter and then sat frozen while the shopper dragged — the
 * reported "the histogram should only show between the two controllers".
 *
 * This file moves that one decision to the client for the duration of a drag.
 * The server keeps computing it, because that is what paints the first frame,
 * what a JavaScript-less browser gets, and what the AJAX layer re-renders once
 * a filter commits. Nothing here changes what is stored or requested.
 *
 * ---------------------------------------------------------------------------
 * THE MAPPING IS GEOMETRIC, NOT ARITHMETIC ON PRICES
 * ---------------------------------------------------------------------------
 * Bars are matched to handles by POSITION ALONG THE TRACK — a handle at 40% of
 * the way along lights bars from 40% of the way along — using the slider's own
 * `min`/`max` as the axis.
 *
 * That is deliberate, and it is not the same as bucketing the price. The
 * histogram and the slider do not always measure the same range: the slider's
 * bounds come from Mageplaza's collection clone with the price filter REMOVED
 * (Model/Layer/Filter/Price::getSliderConfig), while the histogram's come from
 * MIN/MAX(min_price) over the price-FILTERED id set. With no price filter
 * applied the two coincide; once one is applied they diverge, and any highlight
 * computed from prices would then be painting on the wrong axis.
 *
 * Reading the axis off the slider sidesteps that entirely: whatever the bars
 * happen to mean, the lit span always matches where the handles physically are,
 * which is what was actually asked for. (The underlying divergence is a real
 * defect in its own right — the chart visibly rescales when a price filter is
 * applied — but it is a server-side question and is not this file's to fix.)
 *
 * ---------------------------------------------------------------------------
 * WHY THIS COSTS ALMOST NOTHING PER FRAME
 * ---------------------------------------------------------------------------
 * The naive version recolours 19 bars on every mousemove. At a 1000Hz pointer
 * that is 19,000 class writes a second to express a value that changes maybe
 * nineteen times in the whole gesture.
 *
 * Instead this tracks the FIRST and LAST lit bar index and returns immediately
 * when neither has changed — which is almost every event, because a bar is
 * about a nineteenth of the track wide. The DOM is touched only when a handle
 * actually crosses a bar boundary. A full edge-to-edge drag costs on the order
 * of nineteen repaints, not one per frame.
 *
 * The write itself is then deferred to an animation frame, so several crossings
 * inside one frame collapse into a single pass.
 *
 * No per-bar listeners and no per-bar data attributes: bars are evenly spaced
 * by construction, so an index is all the geometry anyone needs.
 *
 * ---------------------------------------------------------------------------
 * DIRECTION
 * ---------------------------------------------------------------------------
 * Nothing here is direction-aware, deliberately. Bar order is DOM order and the
 * container is a plain flex row, so RTL already paints bar 0 at the inline-start
 * (right) edge — which is where the mirrored slider puts its low handle. Indices
 * are the only currency this file deals in; the stylesheet and
 * js/spartrak-price-slider-rtl.js between them own where
 * an index lands on screen.
 */
define(['jquery'], function ($) {
    'use strict';

    var BAR_SELECTOR = '.spartrak-price-histogram__bar',
        MUTED_CLASS = 'spartrak-price-histogram__bar--muted',
        CONTAINER_PREFIX = 'ln_slider_container_';

    /**
     * The slider that belongs to this histogram.
     *
     * They are siblings inside `#ln_slider_container_<code>` (the theme's
     * Mageplaza_LayeredNavigation/templates/layer/filter.phtml), so the
     * attribute code is recoverable from the container id and the slider is
     * `#ln_slider_<code>`. Derived rather than passed as an attribute because
     * the histogram block is created standalone and does not know the code.
     *
     * @param {HTMLElement} element
     * @returns {HTMLElement|null}
     */
    function findSlider(element) {
        var container = element.parentNode,
            code;

        while (container && container.nodeType === 1 &&
            String(container.id).indexOf(CONTAINER_PREFIX) !== 0) {
            container = container.parentNode;
        }

        if (!container || container.nodeType !== 1) {
            return null;
        }

        code = container.id.slice(CONTAINER_PREFIX.length);

        return document.getElementById('ln_slider_' + code);
    }

    /**
     * `mage/apply/main` calls a module that exports a function as
     * `fn(config, element)`.
     *
     * @param {Object} config
     * @param {HTMLElement} element
     */
    return function (config, element) {
        var bars = element ? element.querySelectorAll(BAR_SELECTOR) : [],
            total = bars.length,
            slider = element && findSlider(element),
            $slider,
            axisMin = null,
            axisSpan = 0,
            lastFirst = null,
            lastLast = null,
            pending = false,
            queuedFirst,
            queuedLast;

        // A histogram the block declined to draw, or a price filter rendered
        // without a slider beside it. Nothing to track in either.
        if (!total || !slider) {
            return;
        }

        $slider = $(slider);

        /**
         * Recolour. Runs only from the animation frame below, and only when the
         * lit span actually moved.
         */
        function paint() {
            var i;

            pending = false;

            for (i = 0; i < total; i++) {
                // `toggle` with an explicit second argument, so this is
                // idempotent: re-running it writes nothing the browser has to
                // act on when the class is already in the right state.
                bars[i].classList.toggle(MUTED_CLASS, i < queuedFirst || i > queuedLast);
            }
        }

        /**
         * Map two handle values onto the first and last bar they span.
         *
         * @param {Number} low
         * @param {Number} high
         */
        function update(low, high) {
            var first, last;

            // Read the axis once and keep it. The widget is rebuilt from
            // scratch after every AJAX filter, and this module is re-initialised
            // with it, so a cached axis cannot go stale.
            if (axisMin === null) {
                axisMin = Number($slider.slider('option', 'min'));
                axisSpan = Number($slider.slider('option', 'max')) - axisMin;
            }

            // A catalogue priced entirely at one value. There is no axis to
            // project onto, and the block will not have drawn bars either.
            if (!isFinite(axisMin) || !(axisSpan > 0)) {
                return;
            }

            first = Math.floor(((low - axisMin) / axisSpan) * total);
            last = Math.ceil(((high - axisMin) / axisSpan) * total) - 1;

            if (first < 0) {
                first = 0;
            }

            if (last > total - 1) {
                last = total - 1;
            }

            // THE GUARD THAT MAKES THIS CHEAP. A bar is about 5% of the track,
            // so the overwhelming majority of pointer events land inside the
            // span already painted and stop here without touching the DOM.
            if (first === lastFirst && last === lastLast) {
                return;
            }

            lastFirst = first;
            lastLast = last;

            queuedFirst = first;
            queuedLast = last;

            if (pending) {
                return;
            }

            pending = true;
            window.requestAnimationFrame(paint);
        }

        // `slide` fires per pointer move while dragging; `slidechange` covers
        // the keyboard, a click on the bare track, and any programmatic set.
        // Both are ordinary DOM events triggered on the slider element, so this
        // needs no reference to — and no override of — Mageplaza's widget, and
        // binding before that widget initialises is harmless.
        $slider.on('slide slidechange', function (event, ui) {
            if (ui && ui.values) {
                update(ui.values[0], ui.values[1]);
            }
        });

        /**
         * THE FIRST PAINT IS TAKEN OVER FROM THE SERVER TOO.
         *
         * The block still emits `--muted` from the applied filter, and that
         * remains the no-JavaScript answer — but it cannot be trusted once a
         * price filter is live. The histogram re-buckets itself over the
         * price-FILTERED product set, so after applying 600-1300 every one of
         * the nineteen buckets spans 600-1300, every bucket is therefore inside
         * the applied range, and the server marks them ALL in range. The bars
         * came back fully blue on reload — exactly the reported symptom.
         *
         * Re-deriving the span here from the slider's own handles makes the
         * loaded page agree with what the drag last showed, by the same
         * geometry, with no dependence on the server's idea of the axis.
         *
         * (The re-bucketing itself is a separate, server-side defect: the chart
         * silently rescales when a price filter is applied. It no longer affects
         * the colours, but it is still wrong.)
         */
        function syncFromWidget() {
            var values;

            // Only once Mageplaza has actually built the widget. Before that,
            // `slider('values')` would throw "cannot call methods prior to
            // initialization" rather than return anything useful.
            if (!$slider.data('ui-slider')) {
                return;
            }

            values = $slider.slider('values');

            if (values && values.length === 2) {
                update(values[0], values[1]);
            }
        }

        // Both orders are possible. mage/apply walks `[data-mage-init]` in
        // document order, so the sidebar's mpLayer normally initialises before
        // this histogram inside it — but the two are separate RequireJS loads
        // and either can resolve first, so cover the widget already existing
        // AND the widget arriving later.
        $slider.on('slidecreate', syncFromWidget);
        syncFromWidget();
    };
});
