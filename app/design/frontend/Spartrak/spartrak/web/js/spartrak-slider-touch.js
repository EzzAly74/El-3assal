/**
 * Spartrak — touch-to-mouse bridge for one jQuery UI slider ELEMENT.
 *
 * WHY THIS EXISTS WHEN touch-punch ALREADY DOES THE SAME THING.
 * ===========================================================================
 * jQuery UI's slider is mouse-only. Mageplaza ships jQuery UI Touch Punch to
 * translate touch into the mouse events it listens for, and the theme's
 * requirejs-config shim makes that library load in an order where its patch
 * actually lands (see the long note there). On a cold page load that works:
 * `$.ui.mouse.prototype._mouseInit` is wrapped, and the slider binds
 * touchstart/touchmove/touchend alongside mousedown.
 *
 * IT DOES NOT SURVIVE THE FIRST AJAX FILTER, and that is what this file is
 * for. Measured on the live category page, in a real touch context, reading
 * the AMD `jquery` module before and after one filter apply:
 *
 *     BEFORE  amdPatched=true   sliderHasMirror=true
 *     AFTER   amdPatched=false  sliderHasMirror=true
 *
 * and the events jQuery has bound to #ln_slider_price:
 *
 *     BEFORE  …, touchstart, touchmove, touchend, mousedown, click
 *     AFTER   remove, mousedown, click, …            <- no touch at all
 *
 * The widget is otherwise healthy after the re-render: a synthetic mousedown
 * on a handle still produces slidestart/slide and moves the value. Only the
 * touch bindings are gone, so the handle is draggable with a mouse and inert
 * under a finger — which is exactly the reported "it sticks once the filter
 * applies".
 *
 * WHAT DESTROYS THE PATCH. Something in the AJAX path loads
 * `jquery-ui-modules/mouse` lazily, re-running `$.widget("ui.mouse", …)`.
 * jQuery UI's widget factory, on redefining an existing widget, walks
 * `_childConstructors` and RE-CREATES every child widget against the new
 * base. `ui.slider` is therefore rebuilt from a fresh, unpatched `ui.mouse`,
 * and touch-punch's `_mouseInit` wrapper goes with the old chain. The pair of
 * readings above is the signature of precisely that: the RTL mixin's marker
 * is an OWN property of the slider prototype and is copied onto the
 * re-created child, while the inherited base chain is not.
 *
 * SO THE PROTOTYPE IS THE WRONG LAYER. Any patch installed there can be
 * discarded again by the next lazy widget load; the AJAX filter is simply the
 * trigger we caught. A binding on the ELEMENT cannot be undone by a widget
 * redefinition, and the element is rebuilt on every AJAX render anyway, so
 * re-applying it per render costs one property read when it is already right.
 *
 * Deliberately NOT a second copy of touch-punch installed globally: this
 * touches one element, the price slider, and leaves `$.ui.mouse` alone. Every
 * other jQuery UI widget on the page keeps whatever behaviour it had.
 */
define(['jquery'], function ($) {
    'use strict';

    /**
     * Does jQuery already have touch handlers on this element?
     *
     * THIS IS THE GUARD THAT STOPS THE HANDLE MOVING TWICE PER DRAG. On a cold
     * load touch-punch IS live, so `_mouseInit` has already bound
     * touchstart/touchmove/touchend. Binding ours on top would synthesize a
     * second mousedown/mousemove for every finger movement, and the widget
     * would process each gesture twice.
     *
     * `$._data` rather than a flag of our own, because the thing we need to
     * know is whether SOMEONE ELSE bound them — a private flag could only ever
     * answer whether WE did. It is jQuery's documented-internal event store;
     * wrapped because it is absent on a jQuery built without it.
     *
     * @param {HTMLElement} el
     * @returns {Boolean}
     */
    function hasTouchHandlers(el) {
        var events;

        try {
            events = $._data(el, 'events');
        } catch (e) {
            return false;
        }

        return !!(events && events.touchstart);
    }

    /**
     * Re-dispatch a touch as the mouse event jQuery UI is listening for.
     *
     * `bubbles: true` so it reaches the widget's delegated handlers, and
     * `cancelable: true` so anything downstream can still preventDefault.
     * `button`/`buttons` are set because jQuery UI's `_mouseDown` bails on
     * `event.which !== 1`, and jQuery derives `which` from `button`.
     *
     * @param {Touch} touch
     * @param {String} type
     * @param {EventTarget} target
     */
    function asMouse(touch, type, target) {
        target.dispatchEvent(new MouseEvent(type, {
            bubbles: true,
            cancelable: true,
            view: window,
            detail: 1,
            screenX: touch.screenX,
            screenY: touch.screenY,
            clientX: touch.clientX,
            clientY: touch.clientY,
            button: 0,
            buttons: type === 'mouseup' ? 0 : 1
        }));
    }

    /**
     * @param {jQuery} $slider - one initialised slider element
     */
    return function applyTouchBridge($slider) {
        var el = $slider && $slider[0],
            // The element the gesture STARTED on. jQuery UI binds mousedown on
            // the slider and mousemove/mouseup on the DOCUMENT once dragging,
            // so only the first event goes to the handle; the rest must go to
            // the document or the drag never advances.
            startTarget = null,
            dragging = false;

        if (!el || hasTouchHandlers(el)) {
            return;
        }

        $slider.on('touchstart.spartrakTouch', function (event) {
            var touches = event.originalEvent.touches;

            // Multi-touch is a pinch or a two-finger scroll, never a drag of
            // this handle. Leave it to the browser.
            if (touches.length !== 1) {
                return;
            }

            startTarget = event.target;
            dragging = false;
            asMouse(touches[0], 'mousedown', startTarget);
        });

        $slider.on('touchmove.spartrakTouch', function (event) {
            var touches = event.originalEvent.touches;

            if (!startTarget || touches.length !== 1) {
                return;
            }

            // Only from the SECOND move onward, so a stationary tap is still a
            // tap and the page can still be scrolled if the finger never moves.
            // `touch-action: none` on the handle (components/_plp.less) already
            // stops the browser claiming the gesture there; this covers a drag
            // that began on the track.
            if (dragging) {
                event.preventDefault();
            }

            dragging = true;
            asMouse(touches[0], 'mousemove', document);
        });

        $slider.on('touchend.spartrakTouch touchcancel.spartrakTouch', function (event) {
            var touch = event.originalEvent.changedTouches[0];

            if (!startTarget) {
                return;
            }

            // changedTouches, not touches: by touchend the finger is gone from
            // `touches`, and mouseup still needs a coordinate to land on.
            if (touch) {
                asMouse(touch, 'mouseup', document);
            }

            startTarget = null;
            dragging = false;
        });
    };
});
