/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 *
 * Lets the admin's "New Video" dialog accept a YouTube SHORTS url.
 *
 * ===========================================================================
 * THE BUG, EXACTLY
 * ===========================================================================
 * Magento_ProductVideo/js/get-video-information::_validateURL pulls the id out
 * of a YouTube path with two replaces (get-video-information.js:652) — the
 * first strips a leading slash and an optional `embed/` or `v/` wrapper, the
 * second drops everything from the next slash onwards. (Quoted in prose rather
 * than as source because the second literal ends in a character pair that
 * would close this comment.)
 *
 * The alternation knows `/embed/` and `/v/`. It does not know `/shorts/`. So
 * for https://www.youtube.com/shorts/YUICPbrC-Zg:
 *
 *     /shorts/YUICPbrC-Zg   -> strip leading "/"   -> shorts/YUICPbrC-Zg
 *                           -> strip from first "/" -> "shorts"
 *
 * The id is the literal string "shorts". The dialog then asks
 * googleapis.com/youtube/v3/videos?id=shorts, which is not a video, and the
 * empty result surfaces as the alert the merchant sees:
 *
 *     Error: "Video not found"
 *
 * Nothing is wrong with the url, the api key or the video. The watch-url
 * branch above it is never reached either, because a shorts url carries no
 * `?v=` query and that branch is gated on `href.search`.
 *
 * ===========================================================================
 * THE STOREFRONT WAS NEVER AFFECTED
 * ===========================================================================
 * js/spartrak-video-source (the theme's parser, shared by the PDP gallery and
 * the homepage showcase) already strips `shorts/` and already validates the id
 * against /^[\w-]{11}$/. A shorts url that reaches the catalogue plays. It
 * could just never be SAVED, because the admin dialog refused it first — which
 * is why this fix belongs here and not there.
 *
 * ===========================================================================
 * NORMALISE, DO NOT RE-PARSE
 * ===========================================================================
 * This mixin does not reimplement _validateURL. It rewrites one url shape into
 * the one core already handles correctly — /shorts/ID becomes /watch?v=ID —
 * and hands it to `_super`. Every other url, provider, branch and the whole
 * `forceVideo`/custom-type path stay core's (CLAUDE.md section 9: no
 * duplicated logic, no vendor edit).
 *
 * ONLY THE PARSE IS NORMALISED, NEVER THE FIELD. What is stored as `video_url`
 * is still exactly what the merchant typed, so the media gallery keeps the
 * canonical shorts url and the storefront resolves it with the parser above.
 * Rewriting the input would have changed saved data to work around a client
 * side bug.
 *
 * THE ID SHAPE IS DELIBERATELY THE STOREFRONT'S. Matching /^[\w-]{11}$/ here
 * too means the admin cannot accept an id the storefront would then refuse to
 * build a player for — the two ends agree by construction rather than by
 * coincidence. The theme's module cannot simply be required from adminhtml (it
 * lives in the frontend theme's web/js), so the shape is restated; it is four
 * characters of regex, and the alternative is a shared module for one literal.
 *
 * `/live/` IS NOT HANDLED, ON PURPOSE. It fails in core for the identical
 * reason, but the storefront parser refuses it too — so accepting it here
 * would let a merchant save a video that renders no play button. Widening both
 * ends is a separate decision with its own testing, not a free extra.
 */
define([
    'jquery',
    'jquery-ui-modules/widget'
], function ($) {
    'use strict';

    /**
     * A shorts id, and nothing else. Anchored, exactly 11 url-safe characters,
     * and terminated by a path separator, a query, a fragment or the end of
     * the path — so no part of a longer string can be mistaken for one.
     *
     * @type {RegExp}
     */
    var SHORTS_PATH = /^\/shorts\/([\w-]{11})(?:[/?#]|$)/,

        /**
         * Composed from a hardcoded prefix plus a matched id. No part of the
         * merchant's string survives into the result except those 11
         * characters.
         *
         * @type {String}
         */
        WATCH_PREFIX = 'https://www.youtube.com/watch?v=';

    /**
     * Rewrites a YouTube shorts url as the watch url core understands, and
     * returns anything else untouched.
     *
     * Split with the browser's own parser rather than a regular expression
     * over the whole url — the same technique, and for the same reasons, as
     * core's own `_parseHref`: it is correct about default ports, uppercase
     * hosts, protocol-relative urls and trailing fragments.
     *
     * @param {*} url - whatever was typed into [name="video_url"].
     * @return {*} the url core should parse.
     */
    function toWatchUrl(url) {
        var anchor,
            match;

        // Core's own guard: _validateURL returns a non-string straight back,
        // so this must not turn one into a string on the way in.
        if (typeof url !== 'string' || url === '') {
            return url;
        }

        anchor = document.createElement('a');
        anchor.href = url;

        // youtube.com and its subdomains (www., m.) only. Shorts are not
        // served from youtu.be or from the nocookie host, so neither is
        // matched here rather than being matched and then failing.
        if (!/(^|\.)youtube\.com$/i.test(anchor.hostname)) {
            return url;
        }

        match = SHORTS_PATH.exec(anchor.pathname);

        return match ? WATCH_PREFIX + match[1] : url;
    }

    return function (videoData) {
        $.widget('mage.videoData', videoData || $.mage.videoData, {

            /** @inheritdoc */
            _validateURL: function (href, forceVideo) {
                return this._super(toWatchUrl(href), forceVideo);
            }
        });

        return $.mage.videoData;
    };
});
