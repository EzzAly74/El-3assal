# Product fitment — implementation brief

**SpareTrak.com (ElAssal for Trading & Supply) · Magento 2.4.8**
Written 2026-11-26 against commit `224b47f`.

---

## 0. READ THIS FIRST — you are the implementer

You are a Claude session that has **never seen this codebase or the
conversation that produced this file**. Everything you need is here. Do not
assume anything that is not written down, and do not re-derive the decisions in
§3 — they were made deliberately and the reasons are recorded.

**Before writing any code:**

1. Read `.claude/claude.md` (the project contract — performance is priority #1,
   no hacks, Figma is the visual source of truth, Magento is the data source of
   truth). It overrides anything here that contradicts it.
2. Read `app/code/Spartrak/Catalog/README.md` — the brand → model relation as it
   stands today.
3. Read `app/code/Spartrak/DataTransfer/README.md` — the product Excel sheet.
4. Re-verify the facts in §4 against the actual `vendor/` in front of you. They
   were true at 2.4.8 / commit `224b47f`; a vendor update can change them, and
   **every one of them is load-bearing**.
5. Go through §8 (the gate) with the user before building anything. If the
   answer to §8 is "no", the correct outcome of this brief is to **not build
   it** and say so.

**This is a conditional brief.** The user asked for it so they could decide
later. Nothing in it is approved work.

---

## 1. The business problem, in one page

The store sells diesel-engine, tractor and generator spare parts — 8,908 SKUs,
Arabic-first, RTL.

A spare part is not made for one machine. The same water pump fits the Fiat 80
and the Perkins 1104. The supplier sheet that built this catalogue says so out
loud: it carries rows like `"1103 / 1104"` and `"403 / 404"`.

**What the catalogue can express today** (and this already works — see §2):

- a product carries ONE `brand`
- a product carries MANY `model` values
- every model on the product must belong to that brand (enforced)

So "Fiat 80 and Fiat 1104" is representable and precise.

**What it cannot express:** one part that fits **Fiat 80** *and* **Perkins
1104**. There is only one brand slot.

### Why "just make brand multi-valued too" was rejected

Two reasons, both verified:

1. **It would destroy the brand logos.** `brand` is a Visual Swatch. Magento's
   list of input types that can carry swatches is
   `['select', 'swatch_visual', 'swatch_text']`
   (`vendor/magento/module-swatches/Plugin/Eav/System/Config/Source/InputtypePlugin.php`).
   `multiselect` is not in it. Worse than an immediate break: the logos would
   keep rendering until somebody opens the attribute in **Stores > Attributes**
   and saves it, at which point `Model\Plugin\EavAttribute::convertSwatchToDropdown()`
   calls `cleanEavAttributeOptionSwatchValues()` and **silently deletes every
   swatch row**. The header mega-menu pane, the homepage brand strip and the
   brand landing page all read those logos
   (`Spartrak\Catalog\ViewModel\BrandNavigation`).
2. **It would not actually solve the problem.** Brands `[Fiat, Perkins]` plus
   models `[80, 1104]` does not say whether the part fits Fiat 80 and Perkins
   1104, or also Fiat 1104. You get the cross product, not the pairs. It widens
   the filter and loses the precision that exists today.

**Fitment is the only model that expresses a PAIR.** That is the whole of its
value, and it is the only reason to build it.

---

## 2. The codebase as it stands today

### Modules that matter

| Module | What it owns here |
|---|---|
| `Spartrak_Catalog` | the brand → model relation, the product attributes, the admin "Brands & Models" screen |
| `Spartrak_DataTransfer` | the product Excel import/export (the ONLY bulk data path the business uses) |
| `Spartrak_Homepage` | the cascading part finder (Brand → Model → category levels) |
| `Spartrak_Search` | the header search box |

### The attributes

- **`brand`** — `select`, backend `int`, **Visual Swatch with per-option logos**.
  Filterable, searchable. One per product. **Do not convert it.**
- **`model`** — `multiselect`, backend `text`, backend model
  `Magento\Eav\Model\Entity\Attribute\Backend\ArrayBackend`. Filterable,
  searchable. Converted by
  `Spartrak\Catalog\Setup\Patch\Data\AllowManyModelsPerProduct`.
- **`manufacturer`** — Magento's own, separate concern, Visual Swatch. Not part
  of this.

### The brand → model relation

Table `spartrak_brand_model (brand_option_id, model_option_id)` — a link
between two **EAV option lists**, not between entities. Many-to-many: model
"80" exists once and is linked to Fiat, Russia and Zetor.

The rule, in `Spartrak\Catalog\Api\BrandModelLinksInterface`:

- a model linked to brands may only be paired with those brands;
- a model linked to **no** brand is unconstrained;
- no brand chosen constrains nothing.

Enforced in three places, all reading that one interface:

| Where | Class |
|---|---|
| admin product form, on save | `Spartrak\Catalog\Observer\ValidateBrandModelPair` |
| product Excel sheet, on import | `Spartrak\Catalog\Model\BrandModel\ProductRowValidator` |
| admin product form, the picker | `Spartrak\Catalog\Ui\Product\Form\Modifier\ModelsOfBrand` + `view/adminhtml/web/js/product/models-of-brand.js` |

Managed at **Catalog > Inventory > Brands & Models**, with its own Excel
import/export of the pairs.

### The part finder (the thing a shopper actually uses)

`Spartrak_Homepage`, five fields: **Brand → Model → Part Type → Subassembly →
Part Name**. Its "no dead ends" guarantee comes from reading Magento's own EAV
filter index:

- `Model\ResourceModel\CascadeModelIndex` — which models have products of this brand
- `Model\ResourceModel\CascadeCategoryIndex` — which categories have products with this brand/model
- `Model\Cascade\ModelOptions` — intersects "linked to the brand" with "has products"

Submit goes to the deepest category's URL with `?brand=<optionId>&model=<optionId>`
appended, resolved by Magento's own layered navigation.

### The product Excel sheet

`Spartrak_DataTransfer` wraps **Magento's native product import** — same
validation, same errors, same Import History. All or nothing.

| Class | Role |
|---|---|
| `Model\Product\ColumnSet` | the one column definition, read by export AND import |
| `Model\Product\ProductValues` | reads stored values, used by export and by the change comparison |
| `Model\Product\RowComparator` | skips rows that changed nothing |
| `Model\Product\Importer` | xlsx → CSV → Magento's importer; `normalise()` per column kind |

A column's `kind` is derived from the attribute's `frontend_input`, so
`multiselect` columns got export, comparison and import support **with no code
change at all**. Keep this property in mind — fitment gives it up (§6.4).

### Search

**OpenSearch** (`Magento\OpenSearch\Model\SearchClient` is already plugged in
`app/code/Spartrak/Catalog/etc/di.xml`).

---

## 3. Decisions already taken — do not re-open

| # | Decision | Why |
|---|---|---|
| D1 | `brand` stays a single-valued Visual Swatch | §1 — swatch loss, and it would not solve the problem |
| D2 | `model` stays a multiselect | it works, it is filterable, the Excel sheet supports it for free |
| D3 | The brand → model link table stays | fitment is a layer ABOVE it, not a replacement; it is what keeps a model's brands knowable |
| D4 | No `big bang` migration | §7 — phased, with a stop point after each phase |
| D5 | Fitment data lives in the SEARCH INDEX for filtering | §5.2 — a MySQL join at request time is the one implementation that destroys performance |
| D6 | Existing enforcement (observer, row validator, picker) is NOT removed | until fitment is the filter, the attributes are still what the storefront reads |

---

## 4. Verified facts about this stack — re-check, then trust

These were established by reading `vendor/` at 2.4.8. Each one is load-bearing;
if one is false on your copy, stop and re-plan.

### F1 — A filterable multiselect maps to `keyword` in OpenSearch, and aggregates

There is a comment in
`Spartrak\Catalog\Setup\Patch\Data\AddPartSpecAttributes` saying a multiselect
is unusable because Elasticsearch maps it as `text` and every terms aggregation
fails. **That comment is superseded and says so.** It is true of
`Magento\Elasticsearch\Model\Adapter\FieldMapper\Product\FieldProvider\FieldType\Resolver\CompositeResolver`
(integer → datetime → float → default), which this store does not run.

Both engines shipped with 2.4.8 (`opensearch`, `elasticsearch8`) wire their
field mapper to `elasticsearch5FieldProvider`, whose resolver is
`Elasticsearch5\...\FieldType\Resolver\CompositeResolver` — and that one opens
with `KeywordType`:

```php
if (($attribute->isComplexType() || ...) && !$attribute->isBooleanType()) {
    return ...INTERNAL_DATA_TYPE_KEYWORD;
}
```

`isComplexType()` is true for `select` **and** `multiselect`
(`Product\AttributeAdapter`). Keyword fields aggregate.

### F2 — A multiselect must have `backend_type = 'text'`

Magento's own EAV filter indexer tests it by name:

```php
// Catalog\Model\ResourceModel\Product\Indexer\Eav\Source::_getIndexableAttributes(true)
$select->where('ea.backend_type = ?', 'text')
       ->where('ea.frontend_input = ?', 'multiselect');
```

`_prepareMultiselectIndex()` then reads from `catalog_product_entity_text` and
writes **one row per option** into `catalog_product_index_eav`. That is why the
part finder's queries kept working on a multi-model product with no change.

### F3 — There is an existing, proven hook for adding a custom OpenSearch field

`Spartrak\Catalog\Model\Search\IndexCodesAsWholeTokens` implements
`Magento\Elasticsearch\Model\Adapter\FieldsMappingPreprocessorInterface` and is
injected into `Magento\OpenSearch\Model\SearchClient` via the
`fieldsMappingPreprocessors` array argument (see
`app/code/Spartrak/Catalog/etc/di.xml`). **Copy this pattern for the fitment
field.** You are not inventing an extension point.

### F4 — Magento's import resolves multiselect labels to option ids itself

`Magento\CatalogImportExport\Model\Import\Product\Type\AbstractType::_prepareAttributes()`:

```php
} elseif ('multiselect' == $attrParams['type']) {
    foreach ($this->_entityModel->parseMultiselectValues($rowData[$attrCode]) as $value) {
        $resultAttrs[$attrCode][] = $attrParams['options'][strtolower($value)];
    }
    $resultAttrs[$attrCode] = implode(',', $resultAttrs[$attrCode]);
}
```

The split is a bare `explode(',', ...)` with **no trimming** — which is why
`Spartrak\DataTransfer\Model\Product\Importer::multiselectCell()` exists.
A fitment column gets none of this for free.

### F5 — Swatches are detected from `additional_data`, not `frontend_input`

`Magento\Swatches\Model\SwatchAttributeType::isVisualSwatch()` reads
`additional_data.swatch_input_type`. This is why the logos would survive a
patch-level conversion and then die on the first admin save (§1).

---

## 5. The design

### 5.1 The table

```
spartrak_product_fitment
    product_id        int unsigned  NOT NULL   FK -> catalog_product_entity.entity_id  ON DELETE CASCADE
    brand_option_id   int unsigned  NOT NULL   FK -> eav_attribute_option.option_id    ON DELETE CASCADE
    model_option_id   int unsigned  NOT NULL   FK -> eav_attribute_option.option_id    ON DELETE CASCADE

    PRIMARY KEY (product_id, brand_option_id, model_option_id)
    INDEX (brand_option_id, model_option_id)   -- "which products fit this pair"
    INDEX (model_option_id)                    -- "which products fit this model"
```

Follow the commentary style of `app/code/Spartrak/Catalog/etc/db_schema.xml` —
that file explains *why* each choice was made, and this one must too.

**Size:** 8,908 products × even 20 pairs each = 180,000 rows. This table is
never the bottleneck. Say so in the comment so nobody "optimises" it later.

**On the link field:** use `MetadataPool`'s link field, not a hardcoded
`entity_id` — see `AllowManyModelsPerProduct::moveValuesToText()` for the
precedent and the reason.

### 5.2 How it is filtered — THE decision

**The pair becomes one token in the search index.**

Add a `fitment` keyword field holding `"<brandOptionId>-<modelOptionId>"` per
pair, e.g. `["1-80", "7-1104"]`. Filtering is then **one term query** — the
same cost as the current `brand` filter, arguably cheaper than intersecting
two.

Two pieces:

1. **Mapping** — a `FieldsMappingPreprocessorInterface` adding `fitment` as a
   `keyword` field. Pattern: `IndexCodesAsWholeTokens` (F3).
2. **Data** — the values must reach the document. Extend the fulltext indexer's
   data provider (plugin on
   `Magento\CatalogSearch\Model\Indexer\Fulltext\Action\DataProvider` or the
   `BatchDataMapper\ProductDataMapper`) with one batched query against the
   fitment table per batch of product ids. **One query per batch, never per
   product.**

> ### ❌ DO NOT filter by joining the fitment table in MySQL at request time.
> Fetching product ids from OpenSearch and feeding them into a
> `WHERE product_id IN (...)` — or the reverse — is the one implementation that
> destroys performance on category and search pages. It is the classic 5,000-id
> round trip. If you find yourself writing it, stop and re-read this section.

### 5.3 Layered navigation

This is the part with no free answer, and it must be decided before coding.

The sidebar's الماركة / الموديل filters are aggregations on the `brand` and
`model` fields. Aggregating on `fitment` instead gives buckets labelled
`"1-80"` — meaningless to a shopper.

Two honest options:

- **(A) Keep `brand` / `model` for the sidebar, use `fitment` only for the part
  finder's precise query.** Cheapest. Cost: two descriptions of the same fact,
  which can disagree. This codebase has been burned by exactly that more than
  once (see the "channel derived from the carrier, not our own snapshot" note
  in `.claude/elassal-pickup-mawqef-feature.md` §8). **If you choose this, the
  attributes must be DERIVED from the fitment table on save, never typed
  separately** — that is what stops them drifting.
- **(B) Custom filter renderer** that splits the composite back into labelled
  brand/model buckets. Correct, more work, and the counts need a nested
  aggregation to stay truthful when a brand is already selected.

Recommend (A) with derivation. State the trade-off to the user; do not choose
silently.

### 5.4 Admin UI

The product form needs a repeating grid: one row = brand + model, with the
model select narrowed to that row's brand.

- Magento's `dynamicRows` UI component is the right primitive.
- Extend `Magento\Catalog\Ui\DataProvider\Product\Form\Modifier\Pool` the way
  `Spartrak\Catalog\Ui\Product\Form\Modifier\ModelsOfBrand` already does
  (`app/code/Spartrak/Catalog/etc/adminhtml/di.xml`, sortOrder 200, after the
  `eav` modifier at 10).
- The per-row model narrowing can reuse the rule and the data shape already in
  `ModelsOfBrand` — read it first.
- **The relation still applies per row**: a row's model must be linked to that
  row's brand. Reuse `BrandModelLinksInterface`, do not restate the rule.

### 5.5 The Excel sheet

The business edits the catalogue through this sheet. **A fitment feature the
sheet cannot carry is a fitment feature nobody will fill in.** Treat this as the
primary deliverable, not an afterthought.

Format to propose (decide with the user — §8 Q3):

```
Fitment [fitment]
فيات:80 | بركنز:1104
```

- A new column `kind` in `Model\Product\ColumnSet` (`'fitment'`).
- Export in `Model\Product\ProductValues::value()` — admin labels both sides.
- Comparison in `Model\Product\RowComparator::same()` — as an order-insensitive
  SET of pairs, so a re-uploaded export is still "0 changes".
- Normalisation in `Model\Product\Importer::normalise()` — trim around both
  separators, accept the Arabic comma `،` as the existing kinds do.
- The rows do **not** go through Magento's native importer (it knows nothing
  about this table). Write them in bulk after the import, the way
  `Model\Product\CategoryLinks` already does for categories — read that class,
  it is the exact precedent, including its reindex handling.

### 5.6 Storefront

The PDP can finally say, truthfully:
**"تركب على: فيات 80، بركنز 1104"**. Ride the data on the product's search
document or a single indexed query; never N+1 per row.

---

## 6. The downsides — state these to the user before starting

1. **The Excel sheet loses its free ride.** Everything in §5.5 is hand-written
   code that `multiselect` got for nothing.
2. **The sidebar needs a decision** (§5.3) and one of the two answers creates a
   second source of truth.
3. **Data entry gets slower** — a grid per product instead of two selects.
4. **The migration cannot invent the pairs.** This is the big one. Today's data
   is two independent lists; all a migration can produce is their cross
   product — *exactly the imprecision fitment exists to remove*. The table
   starts life no more accurate than the attributes and only becomes accurate
   as a human reviews products one by one. With 8,908 SKUs that is a data-entry
   project, not a code task.
5. **More moving parts** = more places to drift.

**None of these is a performance problem.** See §9.

---

## 7. Phasing — each phase ships and stops

| Phase | What | Done when |
|---|---|---|
| **0** | Decide. Walk §8 with the user. | There is a written answer to every question in §8. |
| **1** | Table + repository + admin grid + Excel column. Data entry only — nothing on the storefront reads it. | An admin can record pairs and round-trip them through the sheet. The storefront is byte-identical to before. |
| **2** | Backfill from the existing attributes (cross product), clearly marked as unverified. Give the business a way to see which products are reviewed. | Every product has at least the imprecise pairs, and reviewed ones are distinguishable. |
| **3** | Index the `fitment` field, point the part finder at it, resolve §5.3. | The finder returns pair-accurate results; layered navigation still labelled correctly. |

**Stop after each phase and show the user.** Phase 1 is reversible — it adds a
table nothing reads. Phase 3 is not.

---

## 8. The gate — ask these before building

Do not guess any of them.

1. **Will somebody actually enter the pairs?** If no, the whole thing ends at
   the same accuracy it started with and costs a lot. This is the question that
   decides it; ask it first and ask it plainly.
2. **Sidebar: option (A) or (B)?** (§5.3)
3. **Excel format** — one column with a separator, or a second sheet? (§5.5)
4. **Does the PDP show fitment?** If yes, it needs a Figma frame — this project
   does not invent UI (`.claude/claude.md` §3).
5. **What happens to a product with no fitment rows after phase 3?** Invisible
   to the finder, or falls back to the attributes?

---

## 9. Performance — the straight answer

| | Impact |
|---|---|
| Search / filter at request time | **None.** One keyword term instead of two filters. |
| Indexing | Negligible — one extra batched query per batch. |
| The table itself | Negligible at any plausible size. |
| Admin product form | Slightly heavier (a grid). Admin only. |
| Storefront page weight | None, if it rides the search document. |

**The only way this hurts performance is §5.2's forbidden MySQL join.** Get
that right and fitment is free at runtime. The cost of this feature is
engineering time and data entry, not milliseconds.

Per `.claude/claude.md` §4, do not declare any of this confirmed from code
inspection — measure with Lighthouse / DevTools on a category page before and
after phase 3.

---

## 10. Environment notes (verify on your machine)

As of 2026-11-26 on the machine this was written on:

- The repository is **`app/` + `vendor/` only** — there is no `bin/magento`, no
  `pub/`, and no database. You **cannot** run `setup:upgrade`, reindex, or load
  a page. Say so plainly rather than claiming something is verified.
- Unit tests **do** run, and they are the real verification available:

  ```
  php -d extension=php_intl.dll vendor/bin/phpunit --bootstrap vendor/autoload.php app/code/Spartrak
  ```

  Without `-d extension=php_intl.dll` you get 8 `IntlDateFormatter not found`
  errors that are environmental, not real. Baseline at commit `224b47f`:
  **398 tests, 711 assertions, all passing.** Do not finish below that.
- Coding standard:

  ```
  php vendor/bin/phpcs --standard=vendor/magento/magento-coding-standard/Magento2 --severity=6 <paths>
  ```

  Note: `final` is prohibited and static methods raise warnings; some existing
  files already trip both. Match the surrounding file rather than deviating.
- After deploying to a real server: `setup:upgrade`, then
  `setup:static-content:deploy` (needed for any new admin JS), then
  `cache:flush`, then reindex `catalog_product_attribute` and
  `catalogsearch_fulltext`.

---

## 11. House style — this codebase expects it

Read any file in `app/code/Spartrak/` before writing one. The convention is
unusual and deliberate:

- **Comments explain WHY, and record what was tried and rejected.** A class
  header that states the defect it exists to prevent is normal here. Follow it;
  it is the reason this brief could be written at all.
- One rule lives in **one** place, read by every consumer, so two screens
  cannot disagree. `Spartrak\PickupLocation\Model\ConsignmentRequirements` is
  the canonical example.
- Never modify `vendor/` or Magento core.
- Patches are idempotent and say so.
- Arabic/RTL is not an edge case — use logical CSS properties, and test with
  real Arabic strings.

---

*If anything in this file contradicts `.claude/claude.md`, that file wins.*
