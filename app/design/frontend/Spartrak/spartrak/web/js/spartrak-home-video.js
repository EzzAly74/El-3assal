/**
 * Spartrak — product video facade for "شاهد المنتج، وأحكم بنفسك".
 *
 * ===========================================================================
 * WHY A FACADE
 * ===========================================================================
 * Embedding three provider iframes on the homepage would put roughly a
 * megabyte of third-party JavaScript in front of the page's own largest paint,
 * on every visit, for a video most shoppers will never press play on.
 * CLAUDE.md section 4 names that outright — "third-party scripts/tags loading
 * before it".
 *
 * So the card ships the product's real image plus a real play button, and the
 * player is constructed on the FIRST CLICK. Nothing is requested from a third
 * party, and no video byte is fetched, until a shopper asks for it.
 *
 * This is a facade, not a mock: the button is wired to a genuine video that
 * came out of Magento. A product with no video renders no controls at all
 * rather than a button that does nothing.
 *
 * ===========================================================================
 * ONE PARSER, SHARED WITH THE PRODUCT PAGE
 * ===========================================================================
 * The card carries `data-video-url` — `video_url` exactly as Magento's media
 * gallery stored it — and this file does not interpret it. Whose video it is
 * and what its id is are answered by js/spartrak-video-source, which is also
 * what the PDP gallery mixin asks. Two surfaces play the same video, so
 * neither of them owns the definition of one (CLAUDE.md section 9).
 *
 * The security boundary lives in that module: a URL is decomposed, the id is
 * matched against a strict character class, and the embed address is composed
 * from a hardcoded prefix — so no merchant-supplied string reaches an iframe
 * `src`. A URL it does not recognise yields no player, and the poster simply
 * stays.
 *
 * ===========================================================================
 * MUTE IS A URL PARAMETER
 * ===========================================================================
 * Magento's media gallery stores product video as a provider URL, so the
 * player is always an iframe and the control is a parameter on it — which
 * means changing it after playback has begun rebuilds the frame and restarts
 * the video. Driving it without a restart needs that provider's player API
 * loaded, which is exactly the third-party weight this file exists to keep off
 * the homepage. The limit is recorded here rather than hidden.
 *
 * A CAPTIONS TOGGLE USED TO SIT BESIDE IT and was removed on instruction
 * (2026-09-17). The restart above is why it was a poor control to offer: mute
 * is a setting a shopper sets once before pressing play, captions is one they
 * reach for mid-video, and that is exactly when the restart is most
 * destructive. `_stateOf` still reports `captions: false` because the shared
 * parameter builder reads the key — see the note there.
 */
define([
  "jquery",
  "js/spartrak-video-source",
  // `$.mage.__` for the full-screen control's accessible name, which is the
  // one string in this file that changes at runtime and therefore cannot be
  // translated in the template like the others.
  "mage/translate",
  "jquery-ui-modules/widget",
], function ($, videoSource) {
  "use strict";

  $.widget("mage.spartrakHomeVideo", {
    options: {},

    _create: function () {
      // NO DEAD CONTROLS (CLAUDE.md section 15). iPhone Safari has no
      // element full screen at all — `Element.requestFullscreen` is
      // absent and `webkitRequestFullscreen` exists only on <video> —
      // so on that browser the button could never do anything.
      //
      // The decision cannot be made in the template: that markup is
      // inside the full-page cache and one cached copy serves every
      // device. So it is made here, once per section, against the
      // browser's own answer rather than against a user-agent string.
      if (!document.fullscreenEnabled && !document.webkitFullscreenEnabled) {
        this.element.find("[data-video-fullscreen]").remove();
      }

      this._on({
        "click [data-video-play]": this._onPlay,
        "click [data-video-mute]": this._onToggle,
        "click [data-video-fullscreen]": this._onFullscreen,
      });

      // On the DOCUMENT, because full screen can also be left by Escape,
      // by F11 or by the browser's own affordance, and the label has to
      // follow all of them — not just the button. `_on` is the widget's
      // own binder, so both handlers are torn down with the widget and
      // neither leaks.
      this._on(document, {
        fullscreenchange: this._syncFullscreenLabels,
        webkitfullscreenchange: this._syncFullscreenLabels,
      });
    },

    /**
     * The media frame a clicked control belongs to.
     *
     * @private
     */
    _frameOf: function (event) {
      return $(event.currentTarget).closest("[data-video-url]");
    },

    /**
     * The frame's provider and id, resolved once and cached on the element.
     *
     * @param {jQuery} frame
     * @return {{type: String, id: String}|null}
     * @private
     */
    _sourceOf: function (frame) {
      var source = frame.data("spartrakVideoSource");

      if (source === undefined) {
        source = videoSource.parse(frame.attr("data-video-url"));
        frame.data("spartrakVideoSource", source);
      }

      return source;
    },

    /**
     * What the shopper has asked the player for, read off the controls
     * rather than tracked in a second copy of the state.
     *
     * Mute is the only setting there is a control for. `captions` and
     * `loop` are still named because the shared parameter builder reads
     * all three, and handing it an object missing a key would leave the
     * decision to `undefined` rather than to this file:
     *
     *   captions    the toggle was removed on instruction (2026-09-17).
     *   loop        Magento's media gallery has no loop field for an
     *               external video, so there is nothing to honour.
     *   fullscreen  false, so the player draws no expand button of its
     *               own — this card has one, in the overlay band, and two
     *               was the reported defect. See _mount.
     *
     * @param {jQuery} frame
     * @return {{muted: Boolean, captions: Boolean, loop: Boolean, fullscreen: Boolean}}
     * @private
     */
    _stateOf: function (frame) {
      return {
        muted: frame.find("[data-video-mute]").attr("aria-pressed") !== "false",
        captions: false,
        loop: false,
        fullscreen: false,
      };
    },

    /**
     * Play, then pause, then play again — the way a video control behaves
     * everywhere else.
     *
     * ===========================================================================
     * WHAT THIS REPLACED
     * ===========================================================================
     * It used to call _mount() unconditionally. The first press therefore
     * started the video and EVERY LATER PRESS REBUILT THE PLAYER, so the
     * control read as "play" for ever and pressing it during playback threw
     * the shopper back to 00:00. Reported as "it should act as play in
     * youtube, when playing it should be pause".
     *
     * Three states now, in the order they are reached:
     *
     *   no iframe yet   mount it, with autoplay. This is still the first and
     *                   only moment anything is requested from a third party.
     *   playing         post `pause` to the existing player.
     *   paused          post `play` to the existing player.
     *
     * The frame's own `data-video-playing` attribute is the state, so the
     * markup and the behaviour cannot disagree, and the CSS that reveals the
     * player over the poster keys off the same attribute it always did.
     *
     * @private
     */
    _onPlay: function (event) {
      event.preventDefault();

      var frame = this._frameOf(event),
        button = $(event.currentTarget),
        iframe;

      if (!frame.length) {
        return;
      }

      iframe = frame.find("iframe")[0];

      if (!iframe) {
        // FIRST PRESS. The player does not exist yet, so this is a mount
        // with autoplay rather than a command — a command would have
        // nothing to reach.
        this._mount(frame);
        this._setPlaying(frame, button, true);

        return;
      }

      if (frame.attr("data-video-playing") !== undefined) {
        // Only flip the button when the command was actually delivered.
        // A player still booting drops it, and a button that says
        // "paused" over a video that is playing is worse than a press
        // that did nothing.
        if (this._command(frame, iframe, "pause")) {
          this._setPlaying(frame, button, false);
        }

        return;
      }

      if (this._command(frame, iframe, "play")) {
        this._setPlaying(frame, button, true);
      }
    },

    /**
     * Post one command to a frame's player.
     *
     * The provider vocabulary lives in js/spartrak-video-source, which is
     * also where the security boundary is — this file never composes a
     * message or names an origin.
     *
     * @return {Boolean} whether the command was delivered
     * @private
     */
    _command: function (frame, iframe, action) {
      var source = this._sourceOf(frame);

      return source ? videoSource.control(iframe, source, action) : false;
    },

    /**
     * Record playback state in the one place both the CSS and the next
     * click read it from, and keep the control's accessible name honest
     * about what pressing it will do next.
     *
     * NO NEW GLYPH. Figma draws this control in its idle state only — there
     * is no pause mark anywhere in 595:14821 — and CLAUDE.md section 3
     * forbids inventing one. So the playing state is shown the way this very
     * control group already shows an engaged toggle, which
     * components/_homepage-sections.less states outright for the mute
     * button: "an engaged toggle reads as filled rather than as a different
     * glyph — one asset, two states".
     *
     * @private
     */
    _setPlaying: function (frame, button, playing) {
      if (playing) {
        frame.attr("data-video-playing", "");
      } else {
        frame.removeAttr("data-video-playing");
      }

      button
        .attr("aria-pressed", playing ? "true" : "false")
        .attr(
          "aria-label",
          playing ? $.mage.__("Pause video") : $.mage.__("Play video"),
        );
    },

    /**
     * The element currently full screen, whichever prefix the browser
     * uses. One accessor so the three places that ask agree.
     *
     * @return {Element|null}
     * @private
     */
    _fullscreenElement: function () {
      return (
        document.fullscreenElement || document.webkitFullscreenElement || null
      );
    },

    /**
     * Keeps the control's accessible name honest about what pressing it
     * will now do. The GLYPH is swapped in CSS — the button sits inside the
     * frame, so `:fullscreen` on the frame reaches it without any class
     * being toggled here — but an aria-label is not something CSS can
     * restate, so it is set here and only here.
     *
     * Bound to the document rather than to a card, because `fullscreenchange`
     * fires for Escape, F11 and the browser's own exit affordance just as
     * it does for the button. Handling only the click would have left the
     * label reading "Exit full screen" on a card that is no longer full
     * screen — the same class of bug as the icon not changing.
     *
     * @private
     */
    _syncFullscreenLabels: function () {
      var current = this._fullscreenElement();

      this.element.find("[data-video-fullscreen]").each(function () {
        var button = $(this),
          isOpen =
            current !== null &&
            current === button.closest("[data-video-url]")[0];

        button.attr(
          "aria-label",
          isOpen ? $.mage.__("Exit full screen") : $.mage.__("Full screen"),
        );
      });
    },

    /**
     * Full screen, using the browser's own Fullscreen API on the frame.
     *
     * IT IS A TOGGLE, NOT AN ENTRY. Pressing it while this frame is full
     * screen exits — reported, because the control kept requesting full
     * screen on something already full screen and there was no way back
     * out from inside the card.
     *
     * ===================================================================
     * WHY THIS COSTS NOTHING
     * ===================================================================
     * The element handed to the UA is the frame this section already
     * renders — no new node, no clone, no modal, no second player and no
     * library. The provider is not consulted and the iframe is not
     * rebuilt, so an already-playing video keeps playing, at its current
     * position, with its current sound. That is the whole reason this
     * control can exist where the captions toggle it replaced could not:
     * captions were a url parameter, and changing one restarts the video.
     *
     * IT MOUNTS THE PLAYER FIRST IF THERE ISN'T ONE. Pressing expand on a
     * card that has not started is a request to watch it, and a full
     * screen poster with a play button in the middle of it would be a
     * worse answer than simply starting. `_mount` is the same call the
     * play button makes, so this adds no second way to begin playback.
     *
     * @private
     */
    _onFullscreen: function (event) {
      event.preventDefault();

      var frame = this._frameOf(event),
        element = frame[0],
        request,
        exit,
        result;

      if (!element) {
        return;
      }

      // THE EXIT PATH, FIRST. Asked before anything is mounted or
      // requested, because when this frame is already full screen the
      // press means "come back" — there is nothing to start and nothing
      // to enter.
      if (this._fullscreenElement() === element) {
        exit = document.exitFullscreen || document.webkitExitFullscreen;

        if (exit) {
          result = exit.call(document);

          if (result && typeof result.catch === "function") {
            result.catch(function () {});
          }
        }

        return;
      }

      if (!frame.find("iframe").length) {
        this._mount(frame);
      }

      request = element.requestFullscreen || element.webkitRequestFullscreen;

      if (!request) {
        return;
      }

      result = request.call(element);

      // A UA may still refuse — a gesture it does not count, a
      // permissions policy, an already-fullscreen document. The refusal
      // is the answer, not an error to report: the card stays exactly as
      // it was and the video, if it was playing, is still playing. What
      // must not happen is an unhandled rejection in the console of a
      // production storefront, so the promise is settled deliberately.
      if (result && typeof result.catch === "function") {
        result.catch(function () {});
      }
    },

    /**
     * Mute and unmute, without restarting the video.
     *
     * ===========================================================================
     * WHAT THIS REPLACED
     * ===========================================================================
     * It used to flip `aria-pressed` and then call _mount() — a new iframe with
     * a different `mute` parameter, which is a new player from 00:00. That is
     * exactly the report: "when pressing it video restarted". This file's own
     * header presented it as an unavoidable consequence of embedding a provider
     * iframe; it is not. See videoSource.control() for why driving the existing
     * player costs nothing at all.
     *
     * BEFORE PLAYBACK nothing is posted, because there is no player yet. The
     * button simply records the choice and _stateOf() reads it back when play
     * is finally pressed, so the video starts muted or unmuted as asked — which
     * is the one part of the old behaviour that was already right.
     *
     * The button is only flipped once the command has been delivered, so a
     * control that says "unmuted" always means a player that is.
     *
     * STILL `_onToggle` AND NOT `_onMute`: it is written against `aria-pressed`
     * on whatever was clicked, so it stays the generic half of the pair. Mute
     * is its only caller now that the captions control is gone.
     *
     * @private
     */
    _onToggle: function (event) {
      event.preventDefault();

      var button = $(event.currentTarget),
        frame = this._frameOf(event),
        wasMuted = button.attr("aria-pressed") === "true",
        iframe = frame.length ? frame.find("iframe")[0] : null;

      if (
        iframe &&
        !this._command(frame, iframe, wasMuted ? "unmute" : "mute")
      ) {
        // The player is there but did not take the command — it is still
        // booting. Leave the button alone rather than lie about the state.
        return;
      }

      button
        .attr("aria-pressed", wasMuted ? "false" : "true")
        .attr("aria-label", wasMuted ? $.mage.__("Mute") : $.mage.__("Unmute"));
    },

    /**
     * Builds (or rebuilds) the player inside a frame. This is the FIRST
     * moment anything is requested from YouTube or Vimeo — before this
     * click the shopper's browser has spoken to neither.
     *
     * @private
     */
    _mount: function (frame) {
      var source = this._sourceOf(frame),
        iframe;

      if (!source) {
        return;
      }

      iframe = document.createElement("iframe");
      iframe.className = "spartrak-home-showcase__frame";
      iframe.setAttribute(
        "src",
        videoSource.embed(
          source,
          videoSource.params(source, this._stateOf(frame)),
        ),
      );
      iframe.setAttribute("title", frame.attr("data-video-title") || "");
      // ===============================================================
      // NO FULL-SCREEN PERMISSION, AND THAT IS THE POINT
      // ===============================================================
      // A previous pass granted `fullscreen` here so the provider's own
      // expand button would work. REVERSED: this card has its own
      // full-screen control in the overlay band, so the provider's was a
      // SECOND expand button on top of the first — reported, and visible
      // in the player's top-right corner.
      //
      // Withholding the permission is also the correct relationship: the
      // element that goes full screen is the FRAME, which belongs to this
      // document. A third party never needs to take over the screen for
      // that to work, so it is not granted the ability to.
      //
      // The `allowfullscreen` attribute is gone for the same reason, and
      // it is the half that actually hides the provider's button: YouTube
      // renders its control only when the embedding frame permits it.
      // `fs: 0` in the player parameters says so a second time —
      // belt and braces, because these are two independent switches and
      // only one of them is YouTube's documented one. See
      // js/spartrak-video-source.
      //
      // The PDP is untouched and still grants both: it has no control of
      // its own, so there the provider's button is the only way out.
      iframe.setAttribute(
        "allow",
        "autoplay; encrypted-media; picture-in-picture",
      );
      // Third-party content: no reach into this document, and referrer
      // information kept to the origin.
      iframe.setAttribute("referrerpolicy", "strict-origin-when-cross-origin");

      frame.find("iframe").remove();
      frame.append(iframe);
      frame.attr("data-video-playing", "");
    },
  });

  return $.mage.spartrakHomeVideo;
});
