# Multi-brand — implementation plan

**SpareTrak.com (ElAssal for Trading & Supply) · Magento 2.4.8**
Written 2026-11-26 against commit `224b47f`. Supersedes
`.claude/fitment-implementation-brief.md` — see §1 for why.

---

## 0. Read this first

You may be a Claude session that has never seen this codebase. Everything you
need is here.

1. Read `.claude/claude.md` — the project contract. It overrides anything here.
2. Read `app/code/Spartrak/Catalog/README.md` — the brand → model relation.
3. Read `app/code/Spartrak/DataTransfer/README.md` — the product Excel sheet.
4. Read `app/code/Spartrak/Catalog/Setup/Patch/Data/AllowManyModelsPerProduct.php`
   — **this plan is the same operation applied to `brand`**, and that patch's
   header explains every mechanism involved. Copy its shape.
5. Walk §3 with the user before writing code. Three decisions are theirs.

---

## 1. Why this, and not the fitment table

A fitment table (`product × brand × model` pairs) was specified in
`.claude/fitment-implementation-brief.md`. **The catalogue data says it is not
needed.** Measured on `.claude/skills/elassal/data/Import Template Items
Template.xlsx` — 8,908 real items:

| shape | items | risk |
|---|---|---|
| one brand, one model | 2,651 | safe |
| one brand, many models | 207 | safe — already shipped |
| **many brands, no model** | **180** | safe — nothing to pair with |
| many brands, one model | 0 | — |
| **many brands AND many models** | **0** | ← the only dangerous shape |

The objection to multi-brand was the cross product: brands `[Fiat, Perkins]` ×
models `[80, 1104]` claims four combinations when only two are real. **That
shape does not occur in this catalogue — not rarely, at all.**

And it makes sense once you look at the 90 rows. They are gaskets, oil seals,
filters and clutch discs:

```
طقم جوان بركنز نصر 65 4 سلندر    →  نصر / بركنز     (no model)
فلتر زيت فيات 2 استيك نيوهولند   →  نيوهولند / فيات (no model)
اويل سيل فيات 75*100*17           →  نيوهولند / فيات (no model)
```

On these parts the BRAND is the compatibility statement. There is no model to
multiply against.

**Fitment would have cost a full data-entry project to solve a problem the data
does not have.**

### It also fixes a bug that is live right now

11 of the 24 `brand` values in the catalogue are not brands — they are
compounds the flattening produced:

| value | items |
|---|---|
| فيات / روماني | 30 |
| نصر / بركنز | 18 |
| دويتس / ماجروس | 11 |
| نيوهولند / فيات | 10 |
| فيات / بركنز | 5 |
| نيوهولند / فورد | 4 |
| دويتس / نصر | 4 |
| فيات / سام | 3 |
| فيات / فورد | 3 |
| فيات / بركنز / روسي | 1 |
| ماجروس / نصر | 1 |

Those 180 items are findable under **neither** of their brands, and the
compounds appear in the header's brand pane as logo-less non-brands.

---

## 2. What changes, in one page

`brand` becomes a **multiselect**, the same conversion `model` already had:

- `frontend_input` `select` → `multiselect`
- `backend_type` `int` → `text` (**mandatory** — see §5, F2)
- `backend_model` → `Magento\Eav\Model\Entity\Attribute\Backend\ArrayBackend`
- values migrate `catalog_product_entity_int` → `catalog_product_entity_text`
- the brand → model rule becomes "every model must belong to **at least one**
  of the product's brands"
- the 90 compound options are split into their real brands and retired

**The Excel sheet needs no new column kind** — `ColumnSet` derives a column's
kind from the attribute's `frontend_input`, so `brand` becomes a multiselect
column and export, comparison and import all follow. (Read
`Spartrak\DataTransfer\Model\Product\ColumnSet::kind()` to confirm before
relying on it.)

**The one real cost is the brand logos.** See §4.

---

## STATUS — 2026-11-26

| step | state |
|---|---|
| 1 — convert the attribute | ✅ `Setup\Patch\Data\AllowManyBrandsPerProduct` + test |
| 2 — the many-brand rule | ✅ interface, `Links`, observer, sheet validator, picker + JS |
| 3 — split the 11 compound brand options | ⬜ **not started** — rewrites catalogue data, kept as its own reviewable change |
| 4 — split the 207 compound model values | ⬜ superseded — see §6 step 3a, done as a sheet |
| 5 — the sheet | ✅ nothing to do: Q1 answered "comma only" |
| 6 — the logo screen | ⬜ not started, **blocks adding a new brand** |
| 7 — reindex and measure | ⬜ needs a real installation |

413 unit tests pass (was 398). **Nothing has run against a database** — the
patch, the splits and the reindex are all unverified on real data.

---

## 3. Decisions for the user — ANSWERED 2026-11-26

### Q1 — the separator in the sheet

Today the data is written `فيات / روماني` with a slash. Magento's multiselect
separator is a comma, and the export will write `فيات,روماني`.

- **(a)** Migrate once, comma from then on. Clean; admins must stop typing `/`.
- **(b)** Also accept `/` on import, as `Importer::multiselectCell()` already
  accepts the Arabic comma `،`. Kinder to habit; a brand containing a slash
  becomes unrepresentable (there are none today).

> ### ✅ ANSWERED: **(a) — comma only.** `/` is NOT accepted on import.
>
> So `Importer::multiselectCell()` is untouched. The consequence is deliberate
> and worth stating: once step 3 deletes the compound options, a sheet still
> written `نصر / بركنز` names a brand that does not exist and the row is
> **refused with a message**, instead of quietly importing as something else.
> That is the point — it makes the old spelling visible rather than survivable.

### Q2 — brand logos (§4)

Build the small admin screen, or accept that a new brand needs a developer?

> ### ✅ ANSWERED: build it — but as **step 6**, after the conversion.
>
> Until it lands, existing logos keep rendering and a **new** brand has no way
> to get one. That is the one thing in this plan with a deadline attached to
> somebody else's action.

### Q3 — the "80" collision

`80` is three different engines: Fiat (bore 104), MTZ (110), Zetor (102) —
166 items. With brand AND model both filtered the result is still precise, so
this is **not urgent**. But a shopper filtering model `80` with no brand sees
all three. Rename the options (`80 فيات` / `80 زيتور` / `80 روسي`), or leave
it?

> ### ✅ ANSWERED: leave it. A separate problem; not allowed to expand this one.

---

## 4. The brand logos — the only real cost

`brand` is a **Visual Swatch**; its per-option images drive the header pane,
the homepage strip and the brand page (`Spartrak\Catalog\ViewModel\BrandNavigation`).

**Verified, and narrower than it first looks:**

- Swatch-ness is read from `catalog_eav_attribute.additional_data`
  (`swatch_input_type`), **not** from `frontend_input`
  (`Magento\Swatches\Model\SwatchAttributeType`). So after the conversion the
  existing logos **keep rendering** — `BrandNavigation` queries
  `eav_attribute_option_swatch` by option id and never asks what kind of input
  the attribute is.
- The swatch rows are **not** deleted. `Model\Plugin\EavAttribute::convertSwatchToDropdown()`
  only fires when the posted `swatch_input_type` is `dropdown`, and
  `Magento\Swatches\Model\ConvertSwatchAttributeFrontendInput` has cases for
  `swatch_visual`, `swatch_text` and `select` only — **`multiselect` matches
  none of them**, so nothing sets `dropdown` and nothing is cleaned.
- **What IS lost:** the admin's swatch upload panel. Magento offers it only for
  `select` (`Magento\Swatches\Plugin\Eav\System\Config\Source\InputtypePlugin`
  → `['select','swatch_visual','swatch_text']`). So **a brand added after this
  change has no way to get a logo.**

### The fix, and why this shape

Add logo + Arabic name + English name to the existing **Catalog > Inventory >
Brands & Models** screen (`Spartrak\Catalog\Controller\Adminhtml\BrandModel\*`,
`Ui\BrandModel\FormDataProvider`).

This is not a workaround — it is closer to the master data than Magento's own
tool: the customer's `Brands.xlsx` (see §8 for where it lives) already carries
`BrandArName`, `BrandEnName`, `BrandCode` and `Image` per brand. One screen,
one source.

Write the file through the swatch tables Magento already uses
(`eav_attribute_option_swatch`), **not** a new table — then `BrandNavigation`
needs no change at all and the two cannot drift.

**Do not** try to make Magento offer swatches for multiselect by extending
`Magento\Eav\Model\Attribute\FrontendType`'s di config: the conversion class
above would flip `frontend_input` back to `select` on save and undo the whole
change. That path was considered and rejected.

---

## 5. Verified facts — re-check, then trust

**F1 — a filterable multiselect maps to `keyword` in OpenSearch and aggregates.**
The comment in `AddPartSpecAttributes` claiming otherwise is superseded and says
so. This store runs OpenSearch (`Magento\OpenSearch\Model\SearchClient`, wired
in `app/code/Spartrak/Catalog/etc/di.xml`); its field mapper resolves through
`Elasticsearch5\...\FieldType\Resolver\CompositeResolver`, which opens with
`KeywordType`, which returns `keyword` for any `isComplexType()` attribute —
`select` and `multiselect` both.

**F2 — `backend_type` MUST be `text`.** Magento's EAV filter indexer tests it
by name:

```php
// Catalog\Model\ResourceModel\Product\Indexer\Eav\Source::_getIndexableAttributes(true)
$select->where('ea.backend_type = ?', 'text')
       ->where('ea.frontend_input = ?', 'multiselect');
```

`_prepareMultiselectIndex()` then writes **one row per option** into
`catalog_product_index_eav`. That is why the part finder's queries
(`Spartrak\Homepage\Model\ResourceModel\CascadeModelIndex` /
`CascadeCategoryIndex`) keep working unchanged — a product with two brands
appears under each.

**F3 — Magento's import resolves multiselect labels itself**
(`CatalogImportExport\...\Type\AbstractType::_prepareAttributes()`), splitting
on the separator with a bare `explode()` that does **not** trim — which is why
`Spartrak\DataTransfer\Model\Product\Importer::multiselectCell()` exists.

---

## 6. The work, in order

Each step is independently reviewable. Stop and show the user after step 1.

### Step 1 — convert the attribute

New data patch `Spartrak\Catalog\Setup\Patch\Data\AllowManyBrandsPerProduct`.
**Copy `AllowManyModelsPerProduct` almost verbatim** — it already handles the
value migration (`INSERT IGNORE`, never `ON DUPLICATE KEY`, so a re-run cannot
overwrite a list), the `MetadataPool` link field, the filter flags and the
indexer invalidation. Depends on `AddPartSpecAttributes`.

Differences from the model patch, and they matter:

- **Preserve `additional_data`.** Do not touch it. §4 depends on
  `swatch_input_type` surviving.
- Leave the `int` rows in place, as the model patch does — zero runtime cost,
  and it keeps the change reversible.

Unit test it the way `AllowManyModelsPerProductTest` tests its twin.

### Step 2 — the rule, for many brands

`Spartrak\Catalog\Api\BrandModelLinksInterface::rejectedModels()` currently
takes one brand. It needs the many-brand form: **a model is rejected only when
it is linked to brands and none of them is on the product.**

Touches, all of which already read that one interface:

| file | change |
|---|---|
| `Api/BrandModelLinksInterface.php` | new signature / new method |
| `Model/BrandModel/Links.php` | union of the brands' models, still one query |
| `Observer/ValidateBrandModelPair.php` | read brand as a list via `ModelValues::toIds()` |
| `Model/BrandModel/ProductRowValidator.php` | brand cell is now a list too |
| `Ui/Product/Form/Modifier/ModelsOfBrand.php` + its JS | filter by the union of selected brands |

`Model\BrandModel\ModelValues` already parses "array or comma string or null"
for exactly this reason — reuse it for brand, do not write a second parser.

### Step 3 — split the compound brand values

> **CORRECTED 2026-11-26.** This said "data patch". That was the wrong default
> and it was written without thinking it through. The product values are
> **catalogue data**, and this project already owns a first-class Excel
> pipeline for changing catalogue data — with a preview, all-or-nothing
> validation, row-level error messages and a changed-rows-only comparison. A
> patch would bypass every one of those and write blind, on 90 products, with
> no way to look first. `.claude/claude.md` §7 is explicit that admin owns
> content.

**Two pieces, and only the second is code.**

**3a — the product values: a SHEET the admin uploads.**

Generate a product sheet carrying the corrected cells (`فيات,روماني` in place
of `فيات / روماني`) and hand it to the business. They run it through the
existing uploader, which previews the row count before writing anything and
refuses the whole file on any bad row.

It must be generated from a **fresh export of the live catalogue**, never from
the supplier file in `.claude/skills/elassal/data/` — that file is a snapshot
(SKU 7559 exists in Magento and is absent from it), and a sheet built on it
would silently skip whatever has been added since.

Verified on the supplier data, and worth re-checking on the live export:
**every component of every compound already exists as a standalone option**,
for brands and for models alike. So nothing has to be created — the split is
pure rewriting.

Split on a slash **with whitespace around it** (` / `), not a bare `/`: Ford's
real model names are `112/3`, `112/6`, `107/6` — bore over cylinders — and a
bare split would tear them apart. Then **resolve every part against the option
list and abort that row if one does not resolve**, rather than inventing a
value.

**3b — the orphaned options: a small cleanup.**

Once no product uses them, the 11 compound brand options are still in the
attribute and still appear in the brand pane and the layered filter as
logo-less non-brands. Either delete them by hand in
**Stores > Attributes > Product > brand** (11 options, a one-off), or write a
short patch that deletes the options no product references. The
`spartrak_brand_model` foreign keys cascade, so their links go with them.

Prefer by hand unless the business asks otherwise: it is a one-time cleanup,
and a patch that deletes attribute options is a sharp tool to leave in the
repository for ever.

### Step 4 — split the compound model values

The same two pieces, on the same sheet, for the 207 items whose model reads
`1103 / 1104` or `403 / 404`. Now possible because `model` is already a
multiselect. This is the backfill deliberately deferred when the model patch
shipped ("migrate values only, no re-parsing").

**Do 3 and 4 in ONE sheet.** They touch the same rows through the same
uploader, and two passes would mean two previews, two confirmations and a
window where the catalogue is half corrected.

Three model cells are **not splits and must not be treated as any** — they are
data errors, where a BRAND has been typed into the model column:

```
ماسي / R6        2 items
1004 / ماسي      5 items
1006 / ماسي      1 item
```

`ماسي` (Massey) is a brand. Report these to the business and leave them alone;
guessing what was meant is the fabrication `.claude/claude.md` §9 forbids.

### Step 5 — the sheet

Should need no code beyond Q1's separator. **Verify, do not assume:**

- export writes `فيات,روماني`
- a re-uploaded export reports **0 changes** (`RowComparator` compares
  multiselect as an order- and case-insensitive set)
- a row naming an unknown brand is refused, naming the row

### Step 6 — the logo screen (§4)

Independent of 1–5; can run in parallel or after. **It must land before the
business adds a new brand**, or that brand ships without a logo.

### Step 7 — reindex and measure

`setup:upgrade` → `setup:static-content:deploy` → `cache:flush` →
reindex `catalog_product_attribute` and `catalogsearch_fulltext`.

Then measure, per `.claude/claude.md` §4 — do not declare it good from code
inspection:

- a category page's LCP and request count before/after
- the brand filter still buckets, with the right counts
- the part finder still fills its Model list

---

## 7. What this plan deliberately does NOT do

- **No fitment table.** §1.
- **No change to `model`.** It is already a multiselect and it works.
- **No renaming of the colliding `80` options.** Q3 — a separate problem.
- **No fix to the master-data gaps** (§8) — those are data, not code, and they
  do not block any step here.

Keeping these out is the difference between a two-week change and a quarter.

---

## 8. Data faults found while measuring — report, do not fix here

Measured on two sets of files:

- **in the repository** — `.claude/skills/elassal/data/` holds
  `Import Template Items Template.xlsx` (8,908 catalogue items with `brand` and
  `model` columns), `SKUs.xlsx` and `ITEM TREE.xlsx`;
- **supplied separately, NOT in the repository** — `Brands.xlsx` (14 brands)
  and `Models.xlsx` (48 models: `ModelID`, `BrandID`, `ModelName`, `ModelType`,
  `IsTurbo`, `ModelLevel`, `ParentModelID`, `Bore`, `NoCyl`). **Ask the user
  for these before acting on anything in this section** — the numbers below
  came from them and cannot be re-derived from the repository alone.

> **CORRECTED 2026-11-26.** The first version of this section was measured
> with a broken .xlsx reader that silently returned **every other row** — so
> every count was half, and one "fault" (brands missing from `Brands.xlsx`)
> was pure artefact. The figures below are from the fixed reader; the
> supplier file reads **8,908** items, which matches the count
> `.claude/claude.md` records, and that is the check that caught it. If you
> write your own reader, verify it against that number before trusting
> anything it tells you.

Real sizes: **28 brands, 95 models, 8,908 supplier items, 2,474 products
currently in Magento.**

The faults:

1. ~~7 BrandIDs absent from `Brands.xlsx`~~ — **withdrawn, this was the reader
   bug.** Every `BrandID` a model uses resolves.
2. **14 of the 28 brands have no models at all** — كوبوتا, مان, JCB, ماسي,
   فولفو, لامبورجيني, مرسيدس, لانديني, جرار صيني, ايفكو, كوماتسو, شيبورة,
   تاتا, لايلاند.
3. **Two float artefacts** in model names: `MODEL-PR-32` is
   `4.2359999999999998` (should be `4.236`) and `MODEL-PR-33` is
   `4.2030000000000003` (should be `4.203`).
4. **ELEVEN cases of one name used twice inside a single brand**, and this is
   the serious one — it means a flat option list cannot represent the
   catalogue at all:

   | brand | name | the two records differ by |
   |---|---|---|
   | بركنز | 403, 404, 903, 1004, 1103, 1104 | **عادي vs تربو** |
   | بركنز | 704 | bore 97 vs 91 |
   | بركنز | 1306 | bore 109 vs 116 |
   | سام | 105 | 3 vs 4 vs 6 cylinders (**three** records) |
   | ماجروس | 413F, FR | 6 vs 8 cylinders |

   A Magento option called `404` covers a naturally-aspirated and a turbo
   Perkins engine whose pistons are not interchangeable.
5. **`80` is three different engines** — فيات bore 104, روسي 110, زيتور 102.
   Same name, different parts.

Faults 4 and 5 are the same problem — the option list is keyed by NAME where
the master data is keyed by RECORD — and they are Q3, deliberately out of
scope here. Scope is the reason, not size: 4 turns out to be eleven cases,
not one.

Tell the user. Do not silently correct catalogue data.

---

## 9. Environment (verify on your machine)

As of 2026-11-26 on the machine this was written on:

- The repository is **`app/` + `vendor/` only** — no `bin/magento`, no `pub/`,
  no database. You **cannot** run `setup:upgrade`, reindex or load a page. Say
  so rather than claiming something is verified.
- Unit tests run, and are the real verification available:

  ```
  php -d extension=php_intl.dll vendor/bin/phpunit --bootstrap vendor/autoload.php app/code/Spartrak
  ```

  Without `-d extension=php_intl.dll` you get 8 `IntlDateFormatter not found`
  errors that are environmental. Baseline at `224b47f`: **398 tests, 711
  assertions, all passing.** Do not finish below that.
- Coding standard:

  ```
  php vendor/bin/phpcs --standard=vendor/magento/magento-coding-standard/Magento2 --severity=6 <paths>
  ```

  `final` is prohibited and static methods warn; existing files already trip
  both. Match the surrounding file.
- The .xlsx files above can be read with `ZipArchive` + `XMLReader` (both
  available) — see `Spartrak\DataTransfer\Model\Xlsx\Reader` for the approach.

---

## 10. House style

Read any file under `app/code/Spartrak/` before writing one:

- **Comments explain WHY, and record what was tried and rejected.** A class
  header that names the defect it prevents is normal here.
- One rule lives in **one** place, read by every consumer, so two screens
  cannot disagree.
- Never modify `vendor/` or Magento core. Patches are idempotent and say so.
- Arabic/RTL is not an edge case.

---

*If anything here contradicts `.claude/claude.md`, that file wins.*
