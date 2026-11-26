/**
 * Spartrak RTL — price range slider geometry.
 *
 * THE PROBLEM. jQuery UI's slider has no concept of direction. `isRTL` appears
 * in jquery-ui.js only inside the datepicker; the slider widget has no RTL
 * option and no RTL branch. Both halves of its position/value conversion are
 * hard-wired to the physical left edge:
 *
 *     pixelMouse = position.x - this.elementOffset.left - clickOffset.left;
 *     percentMouse = pixelMouse / pixelTotal;
 *     if ( this.orientation === "vertical" ) { percentMouse = 1 - percentMouse; }
 *
 * (_normValueFromMouse). There IS an inversion, but it is gated on VERTICAL — a
 * horizontal slider always measures left to right. And going back the other way,
 * _refreshValue writes a hardcoded `left`:
 *
 *     _set[ that.orientation === "horizontal" ? "left" : "bottom" ] = valPercent + "%";
 *     that.range...css({ left: valPercent + "%" });
 *     that.range...css({ width: ( valPercent - lastValPercent ) + "%" });
 *
 * So values[0] — the LOW price — is always drawn at the physical left. On an
 * Arabic store, where the axis reads right to left, the shopper finds the
 * minimum where they expect the maximum. That is the reported "the controllers
 * are switched" bug, and the selected-range fill is mirrored wrong with it.
 *
 * WHY NOT SWAP THE VALUES. The obvious fix — make handle 0 carry the high price
 * — cannot work. _slide clamps by INDEX, not by position:
 *
 *     newVal = index === 0 ? Math.min( otherVal, newVal ) : Math.max( otherVal, newVal );
 *
 * Handle 0 is pinned at or below handle 1 whatever it is told to mean, so
 * swapping the roles collapses the two handles onto each other. The GEOMETRY has
 * to be mirrored; the values must stay exactly as they are.
 *
 * WHY NOT CSS. `scaleX(-1)` on the track, `direction` on it, or
 * `flex-direction: row-reverse` all move the handles without moving the
 * coordinate space _normValueFromMouse reads, so drag inverts: the handle runs
 * away from the finger. This theme has already been bitten by exactly that and
 * written it down — see spartrak-gallery-rtl-mixin.js, "WHY THIS IS NOT DONE IN
 * CSS". Mirroring both halves here keeps the widget internally consistent.
 *
 * A THIRD SYMPTOM THIS FIXES FOR FREE. _mouseCapture chooses which handle you
 * grabbed by VALUE distance, from this same direction-blind number:
 *
 *     var thisDistance = Math.abs( normValue - that.values( i ) );
 *
 * Today, in RTL, clicking beside the visually-nearer handle picks the other one.
 * Once _normValueFromMouse reports the value actually under the pointer that
 * comes right on its own. A CSS mirror would not have fixed it.
 *
 * AND ONE THAT STAYS IN THE STYLESHEET. components/_plp.less centres the handle
 * with `margin-inline-start: -12px`, which resolves to `margin-right` under RTL.
 * That is correct only once the handle is anchored with `right`, which is what
 * this file does — so the two are coupled, and there is a note at that rule
 * saying so. Do not "fix" it to a physical `margin-left`.
 *
 * ===========================================================================
 * WHY THIS IS CALLED FROM mpLayer AND NOT REGISTERED AS A RequireJS MIXIN
 * ===========================================================================
 * It WAS a mixin on `jquery/jquery-ui`, registered in Spartrak/spartrak_rtl so
 * the English store never even downloaded it. That is the tidier arrangement
 * and it did not work on the live site — the handles stayed unmirrored.
 *
 * Two things can defeat a mixin at that point, and neither is visible from the
 * repository:
 *
 *   1. It only loads if the store view is actually running spartrak_rtl.
 *      `<html dir="rtl">` comes from the LOCALE, not from the theme, so an
 *      Arabic store view assigned the plain Spartrak/spartrak theme renders
 *      right-to-left while loading nothing from the RTL child at all.
 *   2. `$.ui.slider` can be redefined AFTER the patch lands. Magento ships the
 *      split `jquery-ui-modules/slider` as well as this monolithic build, and
 *      whichever executes last wins — a later `$.widget('ui.slider', ...)`
 *      silently replaces the subclass this file installs.
 *
 * Applying the patch from mpLayer's initSlider closes both. That runs in the
 * PARENT theme, so it loads whichever theme is assigned; and it runs in the
 * same tick as `.slider()` itself, so nothing can redefine the widget between
 * the patch and its use.
 *
 * THE COST OF LEAVING THE RTL THEME IS ZERO BEHAVIOUR AND ~2KB. Every mirrored
 * path is gated on `spartrakMirrored()`, which reads the COMPUTED DIRECTION of
 * each slider individually, so on the English store every call falls through to
 * `_super()` unchanged. That is what makes this safe to hoist, and it is the
 * difference between this and spartrak-gallery-rtl-mixin.js — that one reverses
 * unconditionally and genuinely must not be inherited by the LTR store.
 *
 * The guards are deliberately narrow beyond that: only a horizontal,
 * two-handled, `range: true` slider is mirrored. That is the price filter and
 * nothing else. Any other slider keeps core's behaviour rather than inheriting
 * half a mirror.
 *
 * Idempotent — see the marker check below — so calling it on every initSlider
 * costs one property read after the first.
 */
define(['jquery'], function ($) {
    'use strict';

    return function () {
        // jquery/jquery-ui is required from many places; the mixin body runs
        // once, but guard anyway — re-entering $.widget() would stack a second
        // subclass whose _super() is the first, applying the mirror twice and
        // cancelling it out.
        if (!$.ui || !$.ui.slider || $.ui.slider.prototype.spartrakRtlMirror) {
            return;
        }

        $.widget('ui.slider', $.ui.slider, {

            /** Marker for the re-entry guard above. */
            spartrakRtlMirror: true,

            /**
             * Direction is read once per instance, not per event. The widget is
             * rebuilt from scratch after every AJAX filter (mage.apply
             * re-initialises mpLayer), so this cannot go stale.
             *
             * Set BEFORE _super(), because jQuery UI's _create() ends by calling
             * _refreshValue() and that first paint has to be mirrored too —
             * otherwise the handles render LTR and only jump once dragged.
             */
            _create: function () {
                this.spartrakRtl = this.element.length
                    ? window.getComputedStyle(this.element[0]).direction === 'rtl'
                    : false;

                return this._super();
            },

            /**
             * True only for the shape this mixin actually understands.
             *
             * Both overrides below gate on THIS, never on direction alone. If
             * one half mirrored and the other did not, the handle would fight
             * the pointer instead of following it.
             *
             * @returns {Boolean}
             */
            spartrakMirrored: function () {
                return this.spartrakRtl === true &&
                    this.orientation === 'horizontal' &&
                    this._hasMultipleValues() &&
                    this.options.range === true;
            },

            /**
             * Pointer to value, measured from the inline-start (right) edge.
             *
             * Core's arithmetic kept line for line, with the inversion applied
             * AFTER the 0..1 clamp — the same order core uses for `vertical`.
             *
             * _clickOffset needs no adjustment: it is the physical distance
             * between the pointer and the centre of the handle being dragged,
             * taken before any percentage exists, so it is already
             * direction-neutral.
             *
             * @param {Object} position
             * @returns {Number}
             */
            _normValueFromMouse: function (position) {
                var pixelTotal, pixelMouse, percentMouse;

                if (!this.spartrakMirrored()) {
                    return this._super(position);
                }

                pixelTotal = this.elementSize.width;
                pixelMouse = position.x - this.elementOffset.left -
                    (this._clickOffset ? this._clickOffset.left : 0);

                percentMouse = pixelMouse / pixelTotal;

                if (percentMouse > 1) {
                    percentMouse = 1;
                }

                if (percentMouse < 0) {
                    percentMouse = 0;
                }

                percentMouse = 1 - percentMouse;

                return this._trimAlignValue(
                    this._valueMin() + percentMouse * (this._valueMax() - this._valueMin())
                );
            },

            /**
             * Value to pixels, anchored to `right` instead of `left`.
             *
             * `left: ''` is written alongside every `right` because core may
             * already have put an inline `left` on these elements. Two competing
             * inline offsets would place the handle at neither value.
             *
             * Core's `.stop( 1, 1 )` is dropped deliberately. It clears jQuery's
             * animation queue on EVERY call, and this widget is never animated —
             * Mageplaza passes no `animate` option and _mouseCapture sets
             * _animateOff — so it was pure per-frame overhead on the drag path.
             */
            _refreshValue: function () {
                var min, max, span, that, lastPercent, animate, method;

                if (!this.spartrakMirrored()) {
                    return this._super();
                }

                min = this._valueMin();
                max = this._valueMax();
                // Guarded: a catalogue where every product costs the same gives
                // max === min, and the division would park both handles at NaN%.
                span = max - min;
                that = this;

                /*
                 * ANIMATION IS HONOURED HERE EXACTLY AS CORE HONOURS IT, and it
                 * has to be: mpLayer sets `animate` so that a tap on the bare
                 * track GLIDES the handle instead of teleporting it, and on the
                 * Arabic store every repaint comes through this override rather
                 * than through core's. Writing straight to .css() here would
                 * have left that fix working on the English store only.
                 *
                 * `_animateOff` is what keeps a DRAG cheap. Core sets it at the
                 * end of _mouseCapture and clears it in _mouseStop, so the
                 * single repaint from a track tap animates while every frame of
                 * a drag does not.
                 */
                animate = !this._animateOff ? this.options.animate : false;
                method = animate ? 'animate' : 'css';

                this.handles.each(function (i) {
                    var percent = span ? ((that.values(i) - min) / span) * 100 : 0;

                    /*
                     * `.stop( 1, 1 )` was dropped from this override when the
                     * widget could never animate; now that it can, it is back,
                     * for the reason core carries it. It finishes and clears any
                     * in-flight animation before the next target is set, so a
                     * second tap — or a drag begun while a tap is still gliding
                     * — replaces the motion instead of queueing behind it.
                     *
                     * Cheap on the drag path: the queue is empty there, because
                     * `animate` above is false for every one of those frames.
                     */
                    $(this).stop(1, 1)[method]({ left: '', right: percent + '%' }, animate);

                    if (i === 0) {
                        that.range.stop(1, 1)[method]({ left: '', right: percent + '%' }, animate);
                    } else {
                        // `queue: false` so the width runs ALONGSIDE the offset
                        // above rather than after it — core does the same, and
                        // without it the fill would resize only once the
                        // handle had finished moving.
                        that.range[method](
                            { width: (percent - lastPercent) + '%' },
                            { queue: false, duration: animate }
                        );
                    }

                    lastPercent = percent;
                });
            }
        });

        return;
    };
});
