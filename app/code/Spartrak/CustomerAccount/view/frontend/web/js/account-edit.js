/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 *
 * The account card's two dialogs — Figma 821:17158 / overlay 1078:7263.
 *
 * ===========================================================================
 * WHAT IT GATES
 * ===========================================================================
 * The card holds two things Magento will not let a plain form change on its
 * own, and each gets the confirmation the platform actually requires:
 *
 *   PHONE     — `phone_number` is the login identifier and is not posted with
 *               the form at all. Changing it means proving you hold the NEW
 *               number: /phone-auth/otp/send, /phone-auth/otp/verify, then
 *               /phone-auth/account/phonechange, which is the only writer of
 *               the attribute. Nothing is saved until the code checks out, so
 *               abandoning the dialog leaves the shopper signing in with the
 *               number they had.
 *
 *   EMAIL     — core requires the current password
 *               (Account\EditPost::processChangeEmailRequest). The card has no
 *               password box (Figma draws none), so the password is collected
 *               in a dialog at submit time and injected into the card's own
 *               form.
 *
 * PASSWORD CHANGE WAS THE THIRD, AND IS GONE (2026-09-03). The card's تغيير
 * link opened this same dialog with two extra fields; both the link and the
 * fields were removed on an explicit product decision that the profile card
 * must not be able to change a password. What survives is the CURRENT-password
 * prompt above, which authorises an email change and nothing else — so this
 * file no longer has a mode, and `change_password` is never posted from here.
 * Magento's own change-password form (customer/account/edit?changepass=1) and
 * the OTP reset flow are untouched.
 *
 * ===========================================================================
 * THE PASSWORD DIALOG POSTS THROUGH THE CARD, NOT PAST IT
 * ===========================================================================
 * Its field is copied into `#form-validate` as a hidden input and the card is
 * submitted normally. So there is ONE save path — core's `editPost` — rather
 * than a second endpoint that can also change an account. That is the same
 * rule the address dialog follows for the same reason.
 *
 * ===========================================================================
 * WHY THE PHONE IS CHECKED ON SUBMIT AND NOT ON BLUR
 * ===========================================================================
 * A shopper editing the number and then changing their mind should not be
 * chased by a dialog. The comparison is against the SERVER-RENDERED value, so
 * typing a digit and deleting it again leaves the card at rest — the same rule
 * the submit gate applies to the email field.
 */
define(["jquery", "Magento_Ui/js/modal/modal", "mage/translate"], function (
  $,
  modal,
  $t,
) {
  "use strict";

  var SEL = {
    step: "[data-spartrak-dialog-step]",
    error: "[data-spartrak-dialog-error]",
    cancel: "[data-spartrak-dialog-cancel]",

    phoneField: "[data-spartrak-phone-field]",
    phoneInput: "[data-spartrak-phone-input]",
    phoneHint: "[data-spartrak-phone-hint]",

    otpBox: "[data-spartrak-otp-box]",
    otpSubmit: "[data-spartrak-otp-submit]",
    otpResend: "[data-spartrak-otp-resend]",
    otpPhoneValue: "[data-spartrak-otp-phone-value]",

    passwordSubmit: "[data-spartrak-password-submit]",
    currentPassword: "[data-spartrak-dialog-current-password]",
    reveal: "[data-password-toggle]",

    emailInput: '[data-input="change-email"]',
    emailBand: "[data-spartrak-email-band]",
    emailError: "[data-spartrak-email-error]",

    save: ".spartrak-account-card__save",
    /* Everything the validator can mark. Not jQuery's `:input`, which is an
       extension selector and cannot use querySelectorAll. */
    field: "input, select, textarea",
  };

  return function (config, element) {
    var $host = $(element),
      $form = $(config.formSelector),
      $phoneField = $form.find(SEL.phoneField),
      $phoneInput = $phoneField.find(SEL.phoneInput),
      /* As SERVER-RENDERED. See the header for why. */
      initialPhone = String($phoneField.data("currentPhone") || ""),
      hasModal = false,
      pendingPhone = "",
      verificationToken = "",
      $save = $form.find(SEL.save),
      $emailInput = $form.find(SEL.emailInput),
      $emailBand = $form.find(SEL.emailBand),
      $emailError = $form.find(SEL.emailError),
      /* One save at a time. A second press while the first answer is in flight
         would ask twice and, on success, open the dialog twice. */
      emailCheckPending = false,
      /* The address the message under the field is ABOUT, or null for none.
         Seeded from the server-rendered error so a refusal that arrived with
         the page blocks the submit exactly as a live one does. */
      rejectedEmail =
        $emailError.length && !$emailError.prop("hidden")
          ? String($emailInput.val() || "").trim()
          : null;

    /* ------------------------------------------------------------------
     * Dialog plumbing
     * ---------------------------------------------------------------- */

    function showStep(step, title) {
      $host.find(SEL.step).prop("hidden", true);
      $host
        .find('[data-spartrak-dialog-step="' + step + '"]')
        .prop("hidden", false);
      $host.find(SEL.error).prop("hidden", true).text("");

      if (!hasModal) {
        modal(
          {
            type: "popup",
            modalClass: "spartrak-address-modal spartrak-account-dialog-modal",
            title: title,
            buttons: [],
            clickableOverlay: false,
          },
          $host,
        );
        hasModal = true;
      } else {
        $host.modal("setTitle", title);
      }

      $host.modal("openModal");
    }

    function closeDialog() {
      if (hasModal) {
        $host.modal("closeModal");
      }
    }

    function fail(message) {
      $host
        .find(SEL.step + ":not([hidden])")
        .find(SEL.error)
        .text(message || $t("Something went wrong. Please try again."))
        .prop("hidden", false);
    }

    /**
     * Every endpoint in this file answers with the same envelope, so the
     * unwrapping is written once. A `message` on a failure is written to be
     * shown (see AbstractJsonAction); anything else is not surfaced.
     */
    function post(url, data) {
      return $.ajax({
        url: url,
        type: "POST",
        dataType: "json",
        data: $.extend({ form_key: $.mage.cookies.get("form_key") }, data),
        showLoader: true,
      });
    }

    /* ------------------------------------------------------------------
     * Phone change
     * ---------------------------------------------------------------- */

    function typedPhone() {
      var national = String($phoneInput.val() || "").replace(/\D/g, "");

      return national === ""
        ? ""
        : config.dialCode + national.replace(/^0+/, "");
    }

    function phoneChanged() {
      var typed = typedPhone();

      return typed !== "" && typed !== initialPhone;
    }

    function sendCode() {
      pendingPhone = typedPhone();

      return post(config.otpSend, {
        phone: pendingPhone,
        purpose: config.purpose,
      });
    }

    function openOtp() {
      sendCode()
        .done(function () {
          $host.find(SEL.otpPhoneValue).text(pendingPhone);
          $host.find(SEL.otpBox).val("");
          showStep("otp", config.otpTitle || $t("Enter the OTP code"));
          $host.find(SEL.otpBox).first().trigger("focus");
        })
        .fail(function (xhr) {
          /*
           * Not shown in the dialog: the dialog is not open yet, and the
           * reason is almost always about the number the shopper typed —
           * already in use, or their own. It belongs beside the field.
           */
          var payload = xhr.responseJSON || {};

          $phoneField
            .find(SEL.phoneHint)
            .text(
              payload.message || $t("We could not send a code to that number."),
            )
            .prop("hidden", false);
        });
    }

    function submitCode() {
      var code = $host
        .find(SEL.otpBox)
        .map(function () {
          return String($(this).val() || "").trim();
        })
        .get()
        .join("");

      if (code.length !== config.codeLength) {
        fail($t("Please enter the whole code."));

        return;
      }

      post(config.otpVerify, {
        phone: pendingPhone,
        purpose: config.purpose,
        code: code,
      })
        .done(function (response) {
          verificationToken = (response || {}).verification_token || "";

          post(config.phoneCommit, {
            phone: pendingPhone,
            verification_token: verificationToken,
          })
            .done(function () {
              /*
               * The number is committed. Submitting the card now saves
               * the rest of it — and reloads the page, so the field
               * re-renders from the stored value rather than being
               * patched in place.
               */
              initialPhone = pendingPhone;
              submitCard();
            })
            .fail(function (xhr) {
              fail((xhr.responseJSON || {}).message);
            });
        })
        .fail(function (xhr) {
          fail((xhr.responseJSON || {}).message);
        });
    }

    /* ------------------------------------------------------------------
     * Password / email confirmation
     * ---------------------------------------------------------------- */

    function openPassword() {
      $host.find(SEL.currentPassword).val("");

      showStep("password", config.confirmTitle || $t("Confirm your password"));
      $host.find(SEL.currentPassword).trigger("focus");
    }

    /**
     * Copies the dialog's field into the card's form as hidden inputs and
     * submits it. The named inputs live ONLY here, so a card submitted
     * without going through the dialog cannot carry a password at all.
     */
    function submitCard() {
      var current = String($host.find(SEL.currentPassword).val() || "");

      $form.find("[data-spartrak-injected]").remove();

      function inject(name, value) {
        $("<input>", { type: "hidden", name: name, value: value })
          .attr("data-spartrak-injected", "")
          .appendTo($form);
      }

      if (current !== "") {
        inject("current_password", current);
        inject("change_email", "1");
      }

      closeDialog();
      /* `submit()` on the element, not jQuery's `.submit()`: the latter
               would re-run this handler and loop. */
      $form.off("submit.spartrakAccount");
      $form.get(0).submit();
    }

    /**
     * Checks the password BEFORE the card is submitted, and keeps the dialog
     * open when it is wrong.
     *
     * This used to call submitCard() straight away. The dialog therefore closed
     * and posted the whole card without knowing whether the password was
     * right, and a wrong one produced a full page load, core's refusal, and a
     * freshly rendered form with the shopper's typing gone — reported as "once
     * i click save popup dismissed even if i enter wrong password".
     *
     * Nothing about the SAVE moved here. core's EditPost still authenticates
     * the password itself; this only decides whether it is worth sending. See
     * Controller\Account\VerifyPassword on why it grants nothing.
     */
    function submitPassword() {
      var $field = $host.find(SEL.currentPassword),
        $button = $host.find(SEL.passwordSubmit),
        current = String($field.val() || "");

      if (current === "") {
        fail($t("Please enter your current password."));
        $field.trigger("focus");

        return;
      }

      // A second press while the first answer is in flight would verify twice
      // and, on success, submit the card twice.
      if ($button.prop("disabled")) {
        return;
      }

      $button.prop("disabled", true);

      post(config.verifyPassword, { current_password: current })
        .done(function (response) {
          if (response && response.valid) {
            // Left disabled on purpose: submitCard() is about to navigate, and
            // re-enabling would offer a control that cannot be used again.
            submitCard();

            return;
          }

          $button.prop("disabled", false);
          fail((response || {}).message);
          // Cleared rather than left standing, so the next attempt starts from
          // an empty box instead of one the shopper has to correct blind.
          $field.val("").trigger("focus");
        })
        .fail(function (xhr) {
          $button.prop("disabled", false);
          fail((xhr.responseJSON || {}).message);
          $field.trigger("focus");
        });
    }

    /* ------------------------------------------------------------------
     * Save is off while the card cannot be saved
     * ----------------------------------------------------------------
     * Two things can make it un-saveable, and both are already drawn beside
     * the field that caused them: a field Magento's validator has marked, and
     * an email address the server has refused. The button reflects that rather
     * than inviting a press that is going to be rejected.
     *
     * NOTHING IS HIDDEN BY IT. The reasons are on screen, under the fields,
     * before the button ever goes grey — a disabled control whose cause is not
     * visible is the trap this pattern usually is, and it is why the state is
     * derived from messages the shopper can already read.
     */

    /**
     * How many fields the validator currently considers invalid.
     *
     * `numberOfInvalids()`, NOT `form()`. The first reports what validation has
     * ALREADY found; the second RUNS validation, and running it here would mark
     * every untouched required field the moment the shopper typed into one. The
     * card has a defect on record from exactly that eagerness one gate along
     * ("if i enter non valid email password popup also show").
     *
     * No validator yet means nothing has objected, which is the same answer it
     * would give — see cardIsValid(), which reads it the same way.
     */
    function invalidFieldCount() {
      var validator = $form.data("validator");

      return validator ? validator.numberOfInvalids() : 0;
    }

    /**
     * Is the box still holding the address the server refused?
     *
     * Editing it clears the message, so a corrected value never keeps the
     * button locked.
     */
    function emailStillRefused() {
      return (
        rejectedEmail !== null &&
        String($emailInput.val() || "").trim() === rejectedEmail
      );
    }

    function refreshSaveState() {
      $save.prop("disabled", emailStillRefused() || invalidFieldCount() > 0);
    }

    /**
     * The same, on the next tick.
     *
     * Magento's validator keeps its tally from handlers bound to this very
     * form, and which of the two runs first is not ours to choose. Reading a
     * tick later reads it AFTER, whichever way round they are bound — without
     * this the button lags one keystroke behind the error it is about.
     */
    function refreshSaveStateSoon() {
      window.setTimeout(refreshSaveState, 0);
    }

    /* ------------------------------------------------------------------
     * Email availability, asked when the card is saved
     * ----------------------------------------------------------------
     * ON SAVE, AND ONLY ON SAVE. It was briefly asked on a debounce while the
     * shopper typed, which put a request behind an address nobody had
     * submitted yet - several per edit, most of them about half-typed
     * addresses. One press of Save is one question.
     *
     * It runs BEFORE the password dialog opens, which is the whole point of
     * asking early at all: an address another account owns is refused without
     * the shopper being made to fetch their password for a change that was
     * never going to be accepted.
     *
     * THE MESSAGE IS THE SERVER'S, NOT THIS FILE'S. It arrives already
     * translated into the store view's locale, and it is the same sentence
     * Plugin\Customer\RejectTakenEmail renders on the submit, from the same
     * dictionary - so the two cannot word one refusal two ways. See
     * Controller\Account\CheckEmail.
     *
     * IT REPLACES NO VALIDATION. The submit checks again and core checks at
     * the save, because this can be raced by a registration that lands a
     * second later, and because a card posted with JavaScript off never runs
     * it at all.
     */

    function showEmailError(message) {
      $emailError.text(message).prop("hidden", false);
      $emailBand.addClass("spartrak-account-field__band--invalid");
      $emailInput.attr("aria-invalid", "true");
      refreshSaveState();
    }

    function clearEmailError() {
      $emailError.text("").prop("hidden", true);
      $emailBand.removeClass("spartrak-account-field__band--invalid");
      $emailInput.removeAttr("aria-invalid");
      rejectedEmail = null;
      refreshSaveState();
    }

    /**
     * Only enough shape to decide whether a request is worth making. The real
     * rule and the real message are Magento's own `validate-email`, which has
     * already passed by the time this runs (see the submit gate).
     */
    function emailWorthChecking(value) {
      return (
        value !== "" &&
        value !== String($emailInput.prop("defaultValue") || "").trim() &&
        /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)
      );
    }

    /**
     * Ask whether the typed address is free, then carry on with the save.
     *
     * `next` is called for every answer except a clear "no" - including a
     * request that failed outright. A check that could not be MADE is not a
     * refusal, and blocking the card over a dropped request would strand a
     * shopper with a perfectly good address. The server refuses it on the
     * submit if it really is taken.
     */
    function checkEmailThen(next) {
      var value = String($emailInput.val() || "").trim();

      if (!config.checkEmail || !emailWorthChecking(value)) {
        next();

        return;
      }

      if (emailCheckPending) {
        return;
      }

      emailCheckPending = true;

      /* Through post(), so this carries the form key and raises the global
         loader like every other thing that happens when Save is pressed - the
         shopper is waiting on it, which is exactly when a loader belongs. */
      post(config.checkEmail, { email: value })
        .done(function (response) {
          emailCheckPending = false;

          if (response && response.available === false) {
            rejectedEmail = value;
            showEmailError(response.message);
            $emailInput.trigger("focus");

            return;
          }

          next();
        })
        .fail(function () {
          emailCheckPending = false;
          next();
        });
    }

    /* ------------------------------------------------------------------
     * Wiring
     * ---------------------------------------------------------------- */

    /*
     * One submit gate, in priority order: the phone needs a code before
     * anything is saved, and the email needs a password. Neither fires when
     * the shopper only touched their name, so the common save is untouched.
     */
    /**
     * Would the card save if it were posted right now?
     *
     * Asked of jQuery Validate's own instance rather than through
     * `$form.validation('isValid')`, because the widget method throws if the
     * widget has not initialised yet and BOTH it and this file are wired from
     * the same x-magento-init block, whose init order is not guaranteed. No
     * validator yet means nothing has objected, which is the same answer the
     * widget would give.
     */
    function cardIsValid() {
      var validator = $form.data("validator");

      return !validator || validator.form();
    }

    $form.on("submit.spartrakAccount", function (event) {
      /*
       * NOTHING IS CONFIRMED FOR A CARD THAT CANNOT BE SAVED.
       *
       * This gate used to open a confirm step purely on "did the value
       * change", so typing a malformed address and pressing save drew the
       * password dialog ON TOP OF the email field's own validation error — the
       * shopper was asked to authorise a change that was going to be refused
       * either way, and the error was hidden behind the dialog while they did
       * it. Reported with a screenshot: "if i enter non valid email password
       * popup also show".
       *
       * The submit itself is already stopped by Magento's validation widget,
       * which has marked the offending field by the time this returns; all this
       * does is decline to stack a dialog over it.
       */
      if (!cardIsValid()) {
        return;
      }

      /*
       * An address the server has already refused is not submitted again. The
       * message is under the field, the caret goes back to it, and no password
       * is collected for a change that is going to be refused.
       *
       * Only while the box still holds THAT address - editing it clears the
       * message, so a corrected value is never blocked by a stale refusal.
       */
      if (emailStillRefused()) {
        event.preventDefault();
        $emailInput.trigger("focus");

        return;
      }

      if (phoneChanged()) {
        event.preventDefault();
        openOtp();

        return;
      }

      if (
        $form.find("[data-spartrak-injected]").length === 0 &&
        $emailInput.data("emailChanged")
      ) {
        event.preventDefault();
        /* The address is checked first, so the password is never asked for a
           change the store is about to refuse. */
        checkEmailThen(openPassword);
      }
    });

    /* The email field's own script owns the "did it change" decision; this
           only records the answer where the submit gate can read it. */
    /* `focusout` as well as `input`: Magento validates a field when it is left,
       so that is when a mark can appear without a keystroke. */
    $form.on("input change focusout", SEL.field, refreshSaveStateSoon);

    /* On load, because the server may have rendered a refusal into the page —
       the button should be off before the shopper touches anything. */
    refreshSaveState();

    $form.on("input change", SEL.emailInput, function () {
      var $el = $(this),
        value = String($el.val() || "").trim();

      $el.data("emailChanged", $el.val() !== $el.prop("defaultValue"));

      /* Nothing is asked of the server here - see checkEmailThen(). This only
         takes DOWN a message that has stopped being true: the error belongs to
         the address it was about, and the moment the box holds something else
         it is a FALSE error, which is worse than none. */
      if (rejectedEmail !== null && value !== rejectedEmail) {
        clearEmailError();
      }
    });

    $phoneInput.on("input", function () {
      $phoneField.find(SEL.phoneHint).prop("hidden", !phoneChanged());
    });

    $host.on("click", SEL.otpSubmit, submitCode);
    $host.on("click", SEL.passwordSubmit, submitPassword);

    /*
     * Figma's eye reveal, the same one every password field in the login modal
     * has. One glyph exists in the design for both states, so the shown/hidden
     * distinction is carried by aria-pressed and aria-label — inventing a
     * second "hidden" variant is the asset guess CLAUDE.md section 3 forbids.
     *
     * Bound here rather than shared with spartrak-auth.js for the same reason
     * the OTP digit behaviour below already is: that file is in the THEME and
     * this is a MODULE, so reusing it would make a module depend on a theme
     * asset and invert the ownership direction in section 2.
     */
    $host.on("click", SEL.reveal, function (event) {
      var $button = $(this),
        $input = $button.siblings("input"),
        nowVisible = $input.attr("type") === "password";

      event.preventDefault();

      $input.attr("type", nowVisible ? "text" : "password");
      $button
        .attr("aria-pressed", nowVisible ? "true" : "false")
        .attr(
          "aria-label",
          nowVisible ? $t("Hide password") : $t("Show password"),
        );

      // The click moved focus to the button; hand it back so the caret stays
      // where the shopper was typing.
      $input.trigger("focus");
    });
    $host.on("click", SEL.cancel, function (event) {
      event.preventDefault();
      closeDialog();
    });

    $host.on("click", SEL.otpResend, function (event) {
      event.preventDefault();
      sendCode()
        .done(function () {
          $host.find(SEL.otpBox).val("");
          $host.find(SEL.otpBox).first().trigger("focus");
        })
        .fail(function (xhr) {
          fail((xhr.responseJSON || {}).message);
        });
    });

    /* Digit-by-digit advance, and Backspace steps back out of an empty box
           — the behaviour the login modal's OTP step already has. */
    $host.on("input", SEL.otpBox, function () {
      var $box = $(this);

      $box.val(
        String($box.val() || "")
          .replace(/\D/g, "")
          .slice(0, 1),
      );

      if ($box.val() !== "") {
        $box.nextAll(SEL.otpBox).first().trigger("focus");
      }
    });

    $host.on("keydown", SEL.otpBox, function (event) {
      if (event.key === "Backspace" && String($(this).val() || "") === "") {
        $(this).prevAll(SEL.otpBox).first().trigger("focus");
      }
    });
  };
});
