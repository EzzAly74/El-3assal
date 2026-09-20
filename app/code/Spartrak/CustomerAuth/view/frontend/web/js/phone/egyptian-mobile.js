/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 *
 * "Is this an Egyptian mobile number?" — the browser's copy of the answer.
 *
 * ===========================================================================
 * ONE PREDICATE, THREE CALLERS, AND IT LIVES IN THIS MODULE ON PURPOSE
 * ===========================================================================
 * Spartrak_CustomerAuth owns Model\Phone\Normalizer, which is the store's
 * single server-side definition of a usable mobile number — the class that
 * guards sign-up, sign-in and the phone-change OTP, where the number IS the
 * account identity. The client-side mirror of that rule belongs next to it, not
 * scattered across the three surfaces that ask the question:
 *
 *   the login / registration modal   js/spartrak-auth.js
 *   the account address form         Magento_Customer::address/spartrak-form.phtml
 *   the checkout address form        the jsLayout `validation` on both phone fields
 *
 * Before this file, the first of those carried a private copy and the other two
 * carried nothing at all, so `n/a` saved onto an address on a store whose entire
 * delivery process is a phone call.
 *
 * ===========================================================================
 * IT IS A MIRROR, NOT A SECOND AUTHORITY
 * ===========================================================================
 * Model\Validator\PhoneNumbers rejects the same values on the server, for every
 * door including the REST API, and it is the one that decides. This exists to
 * save a round trip on the single most common typo and to put the message under
 * the field the shopper is looking at.
 *
 * Kept deliberately narrow — this exact pattern, nothing more — specifically so
 * it stays a mirror rather than a second, independently-evolving implementation.
 * If the backend's rule changes, this one has to be re-copied by hand, and a
 * narrow, obvious copy is far easier to notice has gone stale than a "clever"
 * equivalent would be.
 *
 * WHAT IT DOES NOT MIRROR, and why that is right: the server folds Arabic-Indic
 * and Persian digits to Latin before testing. Stripping every non-digit here
 * would accept "١٠١٢٣٤٥٦٧٨" only if those code points survived `\D`, which they
 * do not — so the fold is done explicitly below. An Arabic keyboard is the
 * expected input on this store, not an edge case, and a client rule that
 * rejected it would be worse than no client rule at all.
 *
 * ===========================================================================
 * NO DEPENDENCIES BEYOND THE TRANSLATION HELPER
 * ===========================================================================
 * It is required by a `mage/validation` mixin, a `Magento_Ui` validator mixin
 * and a jQuery widget. Pulling jQuery or underscore in here would put them on
 * the critical path of whichever of those loads first, for a string test
 * (CLAUDE.md §4, §13).
 */
define(["mage/translate"], function ($t) {
  "use strict";

  /**
   * U+0660..U+0669 (Arabic-Indic) and U+06F0..U+06F9 (Extended Arabic-Indic,
   * i.e. Persian). Both reach Egyptian storefronts from Android keyboard
   * layouts, and Normalizer::convertNonLatinDigits() folds both.
   */
  var NON_LATIN_DIGITS = /[٠-٩۰-۹]/g,
    /**
     * Bidi marks, zero-width characters and the BOM — what a paste out of a
     * right-to-left document, a WhatsApp message or a mail client carries
     * invisibly. Deleted before anything judges the input, or the whitelist
     * below would reject a correct number that looks identical to an
     * accepted one, on this store's primary locale.
     *
     * Mirrors Normalizer::stripInvisibleMarks().
     */
    INVISIBLE = /[​-‏؜⁦-⁩﻿]/g,
    /**
     * ===============================================================
     * THE CHARACTER WHITELIST, AND THE BUG IT EXISTS FOR
     * ===============================================================
     * `01149576594erwerwerwer` used to pass — here and on the server.
     * Not because the letters were judged acceptable, but because
     * stripping non-digits DISCARDED them, leaving `01149576594`,
     * which is a perfectly good Etisalat number.
     *
     * The strip has to stay: it is what makes `+20 101 234 5678` and
     * `(010) 123-45678` the same number. So the input is judged
     * BEFORE it is stripped, and anything outside this set means the
     * shopper typed something that is not a phone number.
     *
     * Mirrors Normalizer::assertNoStrayCharacters().
     */
    ALLOWED = /^[0-9+\-.()/\s]+$/,
    /**
     * Egypt's national significant number for a mobile: ten digits, always
     * starting with 1, with the second identifying the carrier —
     * 0 Vodafone / 1 Etisalat / 2 Orange / 5 WE. A landline (Cairo "2…",
     * Alexandria "3…") deliberately fails: the number has to be able to
     * receive an SMS. Copied from Normalizer::EGYPT_MOBILE_NSN_PATTERN.
     */
    NSN = /^1[0125]\d{8}$/,
    /** Egypt's country calling code, with or without the `00` / `+` form. */
    COUNTRY_CODE = "20";

  /**
   * @param {String} value
   * @return {String} the same string with every Arabic-Indic digit replaced
   *                  by its Latin counterpart.
   */
  function foldDigits(value) {
    return value.replace(NON_LATIN_DIGITS, function (character) {
      var code = character.charCodeAt(0),
        // 0x0660 and 0x06F0 are both "digit zero" in their block.
        base = code >= 0x06f0 ? 0x06f0 : 0x0660;

      return String(code - base);
    });
  }

  return {
    /**
     * @param {String} value  whatever is in the input, untrimmed.
     * @return {Boolean} true for an empty value — "is this optional" is the
     *                   caller's question, not this one's, and every caller
     *                   already expresses it (`required` on the field, or
     *                   the absence of it).
     */
    isValid: function (value) {
      var folded, digits;

      if (value === null || value === undefined) {
        return true;
      }

      folded = foldDigits(String(value)).replace(INVISIBLE, "");

      /**
       * ===============================================================
       * BLANK IS JUDGED BEFORE THE DIGITS ARE EXTRACTED, NOT AFTER
       * ===============================================================
       * Testing `digits === ''` instead would pass `n/a` and
       * `someone@example.com` — neither contains a digit, so both reduce
       * to the empty string and would have been waved through as "the
       * shopper left it blank". Those are exactly the values this rule
       * exists to stop: they are what the column actually held while it
       * had no validation at all.
       *
       * Normalizer::normalize() draws the same line in the same place —
       * an empty input and a digitless one raise two different
       * exceptions there, and only the first is a blank field.
       */
      if (folded.trim() === "") {
        return true;
      }

      /*
       * Judged before the strip, never after. See ALLOWED above — this is
       * the line that tells `01149576594erwerwerwer` apart from
       * `+20 101 234 5678`, which the digit strip alone cannot do.
       */
      if (!ALLOWED.test(folded)) {
        return false;
      }

      digits = folded.replace(/\D+/g, "");

      // "0020…" — the ITU trunk-to-international prefix. A leading "+"
      // has already been stripped as a non-digit, which is why "+20…"
      // and "0020…" arrive here as the same string.
      if (digits.indexOf("00" + COUNTRY_CODE) === 0) {
        digits = digits.slice(4);
      } else if (digits.indexOf(COUNTRY_CODE) === 0 && digits.length > 10) {
        // A bare country code, as the `+20` form leaves behind. Guarded
        // by the length so "2012345678" — an eleven-digit local number
        // that merely begins with 2 — is not silently re-read as
        // international.
        digits = digits.slice(2);
      } else if (digits.charAt(0) === "0") {
        // The everyday local spelling, "01012345678".
        digits = digits.slice(1);
      }

      return NSN.test(digits);
    },

    /**
     * The sentence the shopper reads. Identical to the one sign-up and
     * sign-in already use, and to Model\Validator\PhoneNumbers's own, so one
     * rule reads as one rule wherever it is met.
     *
     * A function rather than a constant: `mage/translate` is populated
     * asynchronously from the store's translation dictionary, so a string
     * captured at module-definition time can be the untranslated English.
     *
     * @return {String}
     */
    message: function () {
      return $t(
        "Please enter a valid Egyptian mobile number, for example 01012345678.",
      );
    },
  };
});
