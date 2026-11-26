/**
 * Spartrak — "بتدور علي ايه؟" cascading finder (Figma 595:15843), also driving
 * the category page's quick-search dialog.
 *
 * ===========================================================================
 * FIVE FIELDS: BRAND, ITS MODEL, THEN THE CATEGORY CHAIN (2026-11-24)
 * ===========================================================================
 *   1. Brand              [data-finder-brand]      always open
 *   2. Model              [data-finder-model]      the brand's linked models
 *                                                  that have products
 *   3. Part Type          [data-finder-level="1"]  top-level categories
 *   4. Part Subassembly   [data-finder-level="2"]  children of 3
 *   5. Part Name          [data-finder-level="3"]  children of 4
 *
 * Brand and Model come first. Every category level is narrowed to categories
 * holding a product with the chosen brand (and model), so no combination the
 * finder offers can lead to an empty page.
 *
 * Changing a field clears every field after it: a new brand clears Model and
 * the category levels, a new model clears the category levels, a new category
 * level clears the levels below it. So the form can never submit a stale
 * combination such as "Fiat > <a Perkins-only part type>".
 *
 * Part Type is always open, so a shopper may also start from it (no field is
 * required). Its options ship in the page for the no-brand case; once Brand
 * or Model is chosen they are re-fetched for that selection, and the shipped
 * list comes back when both are emptied.
 *
 * Fields are disabled, never hidden: every one keeps its place in the grid,
 * so nothing moves under the shopper's pointer.
 *
 * ===========================================================================
 * REQUESTS
 * ===========================================================================
 * Category levels come from this module's own endpoint, memoised per
 * parent|brand|model, with an in-flight request aborted when the selection
 * changes again. The Model list is never inlined (`model` has thousands of
 * options); it is fetched once Brand is filled, memoised per brand — so a
 * visitor who never gets that far costs no request.
 *
 * ===========================================================================
 * WHERE SUBMIT GOES
 * ===========================================================================
 * The DEEPEST selected category's own URL, plus `?brand=<id>` and
 * `?model=<id>` for whichever are chosen (both are real filterable attributes,
 * so the category page's layered navigation applies them). With no category,
 * the brand's own URL — the one the header's brand tiles use — narrowed to the
 * model if one is chosen. Nothing is synthesised.
 */
define(["jquery", "jquery-ui-modules/widget"], function ($) {
  "use strict";

  $.widget("mage.spartrakCascadeSearch", {
    options: {
      optionsUrl: "",
      modelOptionsUrl: "",
      brandUrls: {},
    },

    _create: function () {
      this.form = this.element.find("[data-finder-form]").first();

      if (!this.form.length) {
        return;
      }

      this.cache = {};
      this.request = null;
      this.loadingLevel = 0;
      this.cta = this.form.find("[data-finder-submit]");
      this.brand = this.form.find("[data-finder-brand]");
      this.model = this.form.find("[data-finder-model]");
      this.modelCache = {};
      this.modelRequest = null;
      // The brand the Model select holds, or is loading.
      this.modelKey = null;
      // The brand|model selection Part Type currently lists.
      this.topKey = "|";
      // Part Type as the page shipped it: the list for "no brand, no model".
      this.initialTop = this._readOptions(this._select(1));
      // True while the last search is being replayed; any choice the
      // shopper makes ends the replay rather than racing it.
      this.restoring = false;

      this._on({
        "change [data-finder-level]": this._onLevelChange,
        "change [data-finder-brand]": this._onBrandChange,
        "change [data-finder-model]": this._onModelChange,
        "submit [data-finder-form]": this._onSubmit,
      });

      // Re-read the real state on init, so a form restored by the
      // browser's back/forward cache — values back, no `change` fired —
      // does not strand a filled form behind disabled controls.
      this._syncChain();

      this._restore();
    },

    /**
     * ===================================================================
     * THE LAST SEARCH SURVIVES "BACK"
     * ===================================================================
     * The choice is written to sessionStorage at submit and replayed here
     * in chain order: Brand, then Model once its list has arrived, then
     * each category level once its list (for that brand and model) has
     * loaded. sessionStorage, not localStorage: it is this tab's history
     * being resumed, not a preference to carry into a new visit. Storage
     * access is wrapped because it throws in some private modes, and a
     * finder that cannot remember must still work.
     *
     * Skipped when Brand or Part Type already holds a value — that is the
     * back/forward cache having restored the page itself.
     */
    _storageKey: "spartrak.homeFinder",

    _remember: function () {
      var state = {
        brand: this.brand.val() || "",
        model: this.model.val() || "",
        levels: [],
      };

      for (var i = 1; i <= 3; i++) {
        state.levels.push(this._select(i).val() || "");
      }

      try {
        window.sessionStorage.setItem(this._storageKey, JSON.stringify(state));
      } catch (e) {
        // Storage unavailable: the search itself is unaffected.
      }
    },

    _restore: function () {
      var state,
        self = this;

      if (this._select(1).val() || this.brand.val()) {
        return;
      }

      try {
        state = JSON.parse(
          window.sessionStorage.getItem(this._storageKey) || "null",
        );
      } catch (e) {
        return;
      }

      if (!state || !$.isArray(state.levels)) {
        return;
      }

      this.restoring = true;

      var brandSet = this._setIfOffered(this.brand, state.brand);

      if (brandSet) {
        this._syncChain();
      }

      this._modelsReady()
        .then(function () {
          if (!self.restoring) {
            return $.Deferred().reject().promise();
          }

          if (
            !self.model.prop("disabled") &&
            self._setIfOffered(self.model, state.model)
          ) {
            self._syncChain();
          }

          return self._refreshTop();
        })
        .then(function () {
          if (!self.restoring) {
            return $.Deferred().reject().promise();
          }

          return self._restoreLevel(state.levels, 1);
        })
        .always(function () {
          self.restoring = false;
        });
    },

    /**
     * Sets `level` from the saved state, then loads its children and
     * restores the level below. Resolves when the category part of the
     * chain is as far as the saved state goes; rejects if a lookup failed
     * or the shopper took over in the meantime.
     */
    _restoreLevel: function (levels, level) {
      var select = this._select(level),
        value = levels[level - 1],
        self = this;

      if (!this.restoring || !value || !this._setIfOffered(select, value)) {
        return $.Deferred().resolve().promise();
      }

      this._syncCta();

      if (level >= 3) {
        return $.Deferred().resolve().promise();
      }

      return this._loadLevel(level + 1, value).then(function () {
        if (!self.restoring) {
          return $.Deferred().reject().promise();
        }

        return self._restoreLevel(levels, level + 1);
      });
    },

    /**
     * Selects `value` only if the control still offers it — a category,
     * brand or model removed since the search simply is not restored.
     */
    _setIfOffered: function (select, value) {
      if (
        !value ||
        !select.length ||
        !select.find('option[value="' + String(value).replace(/"/g, "") + '"]')
          .length
      ) {
        return false;
      }

      select.val(value);

      return true;
    },

    _select: function (level) {
      return this.form.find('[data-finder-level="' + level + '"]');
    },

    /**
     * The options after the placeholder, as the endpoint would return them.
     */
    _readOptions: function (select) {
      var options = [];

      select
        .find("option")
        .slice(1)
        .each(function () {
          options.push({
            value: this.value,
            label: this.textContent,
            url: this.getAttribute("data-url") || "",
          });
        });

      return options;
    },

    /**
     * Gates Model and the button. Called after every change and every
     * load, and idempotent. Category levels gate themselves in _fill().
     */
    _syncChain: function () {
      // Brand is always open. Only on an install with no Brand field does
      // Model fall back to listing every model with products.
      var brandDone = this.brand.length ? !!this.brand.val() : true;

      if (this.model.length) {
        if (brandDone) {
          this._loadModels();
        } else if (this.modelKey !== null || this.model.val()) {
          this._clearModels();
        }

        this.model.prop(
          "disabled",
          !brandDone || this.model.find("option").length <= 1,
        );
      }

      this._syncCta();
    },

    /**
     * NEW2B-5654. The button is enabled by any value at all.
     */
    _syncCta: function () {
      if (!this.cta.length) {
        return;
      }

      var hasAny =
        !!this.brand.val() || !!this.model.val() || !!this._deepestSelected();

      this.cta.prop("disabled", !hasAny);
    },

    _onBrandChange: function () {
      this.restoring = false;

      // Model and every category level depended on the old brand.
      this._clearModels();
      this._abortLevelRequest();
      this._resetFrom(1);
      this._syncChain();
      this._refreshTop();
    },

    _onModelChange: function () {
      this.restoring = false;

      // The category levels were narrowed to the old model.
      this._abortLevelRequest();
      this._resetFrom(1);
      this._refreshTop();
      this._syncCta();
    },

    _onLevelChange: function (event) {
      var select = $(event.currentTarget);
      var level = parseInt(select.attr("data-finder-level"), 10) || 0;
      var value = select.val();

      this.restoring = false;

      // The levels after this one are now meaningless — including a
      // lookup still in flight for them, which would otherwise refill a
      // level the shopper has just emptied.
      this._abortLevelRequest();
      this._resetFrom(level + 1);

      if (value && level < 3) {
        this._loadLevel(level + 1, value);
      }

      this._syncCta();
    },

    /**
     * Empties and disables every category level from `level` downwards.
     */
    _resetFrom: function (level) {
      for (var i = level; i <= 3; i++) {
        var select = this._select(i);

        if (!select.length) {
          continue;
        }

        // Keep the placeholder option, drop everything after it.
        select.find("option").slice(1).remove();
        select.val("");
        select.prop("disabled", true);
      }

      if (level <= 1) {
        this.topKey = null;
      }
    },

    /**
     * Puts the right Part Type list in place for the current brand/model:
     * the list the page shipped when neither is chosen, the narrowed list
     * from the endpoint otherwise. Resolves once Part Type is filled.
     */
    _refreshTop: function () {
      var key = (this.brand.val() || "") + "|" + (this.model.val() || "");
      var top = this._select(1);

      if (!top.length || key === this.topKey) {
        return $.Deferred().resolve().promise();
      }

      this.topKey = key;

      if (key === "|") {
        this._fill(top, this.initialTop);

        return $.Deferred().resolve().promise();
      }

      return this._loadLevel(1, "");
    },

    /**
     * Fills `level` with the children of `parentId` ("" = the store root)
     * for the current brand and model. Returns a promise that resolves once
     * the level is filled (or found to be empty) and rejects if the lookup
     * failed or was superseded — the restore chains on it; the change
     * handlers ignore it.
     */
    _loadLevel: function (level, parentId) {
      var select = this._select(level),
        brand = this.brand.val() || "",
        model = this.model.val() || "",
        key = parentId + "|" + brand + "|" + model,
        self = this;

      if (!select.length || !this.options.optionsUrl) {
        return $.Deferred().reject().promise();
      }

      this._abortLevelRequest();

      if (this.cache[key]) {
        this._fill(select, this.cache[key]);
        this._syncCta();

        return $.Deferred().resolve().promise();
      }

      var data = {};

      if (parentId) {
        data.parent = parentId;
      }

      if (brand) {
        data.brand = brand;
      }

      if (model) {
        data.model = model;
      }

      var request = $.ajax({
        url: this.options.optionsUrl,
        data: data,
        type: "GET",
        dataType: "json",
      })
        .done(function (response) {
          var options = response && response.options ? response.options : [];

          self.cache[key] = options;
          self._fill(select, options);
        })
        .fail(function (jqXhr, status) {
          if (status !== "abort") {
            // A failed lookup reads as a leaf: the finder stays usable
            // at the fields that did resolve instead of blocking.
            self._resetFrom(level);
          }
        })
        .always(function () {
          if (self.request === request) {
            self.request = null;
            self.loadingLevel = 0;
            self._syncCta();
          }
        });

      this.request = request;
      this.loadingLevel = level;

      return request.then(function () {
        return undefined;
      });
    },

    /**
     * Drops the in-flight level lookup. The reference is cleared BEFORE
     * abort(), because jQuery runs the aborted request's callbacks
     * synchronously and its `always` must see that it is no longer the
     * current request.
     */
    _abortLevelRequest: function () {
      var request = this.request;

      this.request = null;
      this.loadingLevel = 0;

      if (request) {
        request.abort();
      }
    },

    /**
     * Replaces `select`'s options after its placeholder and enables it only
     * if there is something to choose.
     */
    _fill: function (select, options) {
      select.find("option").slice(1).remove();
      select.val("");

      if (!options.length) {
        select.prop("disabled", true);

        return;
      }

      var fragment = document.createDocumentFragment();

      options.forEach(function (option) {
        var el = document.createElement("option");

        el.value = option.value;
        el.textContent = option.label;

        if (option.url) {
          el.setAttribute("data-url", option.url);
        }

        fragment.appendChild(el);
      });

      // One append, not one per option — the select is touched once.
      select[0].appendChild(fragment);
      select.prop("disabled", false);
    },

    _clearModels: function () {
      // Cleared before abort() for the same reason as _abortLevelRequest.
      var request = this.modelRequest;

      this.modelRequest = null;

      if (request) {
        request.abort();
      }

      this.modelKey = null;
      this.model.find("option").slice(1).remove();
      this.model.val("");
      this.model.prop("disabled", true);
    },

    /**
     * Loads the Model list for the current brand, unless the select already
     * holds (or is loading) exactly that list.
     */
    _loadModels: function () {
      var key = this.brand.val() || "",
        self = this;

      if (!this.options.modelOptionsUrl || key === this.modelKey) {
        return;
      }

      this._clearModels();
      this.modelKey = key;

      if (this.modelCache[key]) {
        this._fill(this.model, this.modelCache[key]);

        return;
      }

      var request = $.ajax({
        url: this.options.modelOptionsUrl,
        data: key ? { brand: key } : {},
        type: "GET",
        dataType: "json",
      })
        .done(function (response) {
          var options = response && response.options ? response.options : [];

          self.modelCache[key] = options;

          if (self.modelKey === key) {
            self._fill(self.model, options);
          }
        })
        .always(function () {
          if (self.modelRequest === request) {
            self.modelRequest = null;
            // A failed list leaves Model disabled; the rest of the
            // finder still searches without it.
            self._syncChain();
          }
        });

      this.modelRequest = request;
    },

    /**
     * Resolves once no Model list is in flight — for the restore, which
     * has to wait for the list before it can select a model in it.
     */
    _modelsReady: function () {
      return this.modelRequest
        ? this.modelRequest.then(null, function () {
            return $.Deferred().resolve().promise();
          })
        : $.Deferred().resolve().promise();
    },

    /**
     * The deepest level that actually has a selection.
     */
    _deepestSelected: function () {
      for (var i = 3; i >= 1; i--) {
        var select = this._select(i);

        if (select.length && select.val()) {
          return select.find("option:selected");
        }
      }

      return null;
    },

    _withParam: function (url, name, value) {
      if (!value) {
        return url;
      }

      return (
        url +
        (url.indexOf("?") === -1 ? "?" : "&") +
        name +
        "=" +
        encodeURIComponent(value)
      );
    },

    _onSubmit: function (event) {
      event.preventDefault();

      var selected = this._deepestSelected();
      var brand = this.brand.val();
      var model = this.model.val();
      var destination = "";

      if (selected && selected.attr("data-url")) {
        destination = this._withParam(
          selected.attr("data-url"),
          "brand",
          brand,
        );
        destination = this._withParam(destination, "model", model);
      } else if (brand && this.options.brandUrls[brand]) {
        // No category chosen: go exactly where the header's tile for
        // this brand goes, narrowed to the model if one is chosen.
        destination = this._withParam(
          this.options.brandUrls[brand],
          "model",
          model,
        );
      } else if (model) {
        destination = this.model.find("option:selected").attr("data-url") || "";
      }

      if (!destination) {
        // Nothing chosen at all — put the shopper in the first control
        // rather than navigating somewhere arbitrary.
        this.form.find("select").filter(":enabled").first().trigger("focus");

        return;
      }

      this._remember();
      window.location.assign(destination);
    },

    _destroy: function () {
      if (!this.form.length) {
        return;
      }

      this._abortLevelRequest();
      this._clearModels();
    },
  });

  return $.mage.spartrakCascadeSearch;
});
