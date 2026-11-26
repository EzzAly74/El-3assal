# Spartrak_Catalog

Catalog extensions for the storefront: specification attributes, item codes,
search tuning, category hero/promo, brand navigation, SVG swatches — and the
**brand → model relation** described here.

## One SKU, many models

`model` is a **multiselect** (`Setup\Patch\Data\AllowManyModelsPerProduct`).
A spare part is not made for one machine — the same pump fits the 80 and the
1104 — and the attribute now says so.

`brand` stays **single-valued**, deliberately: it is a Visual Swatch whose
per-option logos drive the header pane, the homepage strip and the brand page
(`ViewModel\BrandNavigation`), and Magento only offers swatches on a
single-select. Making it a multiselect would take brand artwork away from the
admin's own screen.

What the conversion involves, and why, is in the patch's own header: the
values move from `catalog_product_entity_int` to `catalog_product_entity_text`
(`backend_type` **must** be `text` — that is what Magento's EAV filter indexer
tests before it will index a multiselect), `backend_model` becomes core's
`ArrayBackend`, and both the product-EAV and the search indexers are
**invalidated**, not run. **A reindex is required before the filter and the
part finder are correct.**

> `AddPartSpecAttributes` records that a multiselect was tried and abandoned
> because Elasticsearch would map it as a text field and every aggregation
> would fail. That is true of
> `Elasticsearch\…\FieldType\Resolver\CompositeResolver`, which this store does
> not run: both 2.4.8 engines (`opensearch`, `elasticsearch8`) wire their field
> mapper to `elasticsearch5FieldProvider`, whose resolver opens with
> `KeywordType` — and that returns **keyword** for any `isComplexType()`
> attribute, `multiselect` included. Keyword fields aggregate. The full class
> list is in `AllowManyModelsPerProduct`.

Nothing downstream needed changing for the extra values, and that is a
property of the design rather than luck: Magento's EAV filter index writes
**one row per option**, so the part finder's two queries
(Spartrak_Homepage `CascadeModelIndex`, `CascadeCategoryIndex`) see a
two-model product under both of its models with no new code, and the product
sheet already had a `multiselect` column kind on both sides
(`ProductValues`, `RowComparator`).

## Brand → model links

Which `model` options belong to which `brand` option. Table
`spartrak_brand_model` (`etc/db_schema.xml`): two option ids, primary key on
the pair, index on the model, foreign keys to `eav_attribute_option` cascading
on delete.

- **Many-to-many.** The customer's master data has model "80" under Fiat,
  Russia and Zetor: one option, three links. "Same model, many SKUs" needs no
  link at all — products point at the model.
- **The rule** (`Api\BrandModelLinksInterface`): a model linked to brands may
  only be paired with those brands; a model with no links is unconstrained; a
  brand with no links shows, in the finder, every model its products carry. So
  the relation can be loaded gradually without breaking anything.
- **With many models the rule is applied per model**, unchanged in substance:
  a product is legal when *every* model it carries belongs to its brand.
  `rejectedModels()` answers with the ones that do not — one indexed query for
  the whole list — and both enforcement points name every offender in one
  message, because correcting a sheet one model per upload is not a workflow.

### Where it applies

| Surface | Effect |
|---|---|
| Part finder (homepage + category quick search) | Model lists the brand's linked models that have products (Spartrak_Homepage `Model\Cascade\ModelOptions`). |
| Excel product import | Rows creating a product or changing Brand/Model must pair every model in the cell with one of its brands (`Model\BrandModel\ProductRowValidator`). |
| Admin product form | The Model picker offers only the brand's models (`Ui\Product\Form\Modifier\ModelsOfBrand`), and the same rule is enforced on save when the brand or the model SET changes (`Observer\ValidateBrandModelPair`, adminhtml only). |

### The product form's Model picker

`Ui\Product\Form\Modifier\ModelsOfBrand` swaps the Model field's component for
`view/adminhtml/web/js/product/models-of-brand.js`, which extends the stock
multiselect and narrows its options to the brand chosen on the same form —
re-filtering as the Brand field changes, through an `imports` on
`${ $.provider }:data.product.brand`.

**It enforces nothing.** The observer still refuses a bad pair on save. This is
the same rule said earlier, where it costs the admin nothing; a picker is not
an enforcement point and JavaScript is not a validator.

Three things about it are deliberate:

- **Magento's own `filterBy` cannot express this.** `Magento_Ui/js/form/element/select.js`
  filters with `item[field] === value` — one option, one scalar — and a model
  belongs to many brands ("80" is Fiat, Russia and Zetor). An option cannot
  carry three values in one property.
- **A model the product already carries is never hidden**, whatever the brand
  says. Dropping a selected option removes it from the form, and the next save
  would silently delete a model from the product — on exactly the legacy rows
  whose pair predates the links. The observer has the same shape: it checks a
  pair only when somebody changes it.
- **With no links loaded, or no Brand field on the form, the stock picker is
  left alone** — no map in the form config and no component to go wrong on a
  store that does not use the relation.

The model set is compared through `Model\BrandModel\ModelValues`, never
`Product::dataHasChangedFor()`: core would compare the stored `"12,13"` with
the form's posted `['12','13']` and call every save a change, which would
apply the rule to products nobody edited.

Not enforced: Magento's own System > Data Transfer > Import and mass "Update
attributes" (no product-save event). Use the Excel import for brand/model data.

### Admin

**Catalog > Inventory > Brands & Models** (`Spartrak_Catalog::brand_models`)

- Every brand with its linked models; **Edit** opens a searchable multi-select
  of all models (Magento's ui-select).
- **Export to Excel**: one row per pair, `Brand [brand]` / `Model [model]`,
  admin labels.
- **Import from Excel**: same format. For every brand the sheet names, its
  model list becomes exactly the sheet's; other brands are untouched. Brands
  must exist (they carry a logo and appear on the storefront) — an unknown
  brand is an error naming the row. Unknown models are **created** in the
  Model attribute (one attribute save). Labels match admin labels first, then
  store labels, ignoring case, spacing and Arabic-Indic digits; a label shared
  by two options is reported, never guessed. All or nothing.

Model options are created through the attribute resource rather than
`AttributeOptionManagementInterface::add()`, whose label check also matches
option IDs — fatal for numeric model names (see `ModelOptionCreator`).

## One manufacturer attribute

`manufacturer` (Magento's own, Visual Swatch with logos) is the store's
manufacturer. `part_manufacturer` (الشركة المصنعة) duplicated it and is retired
by `RetirePartManufacturer`: no filter, not searchable, not on the product page,
not exported to Excel. The attribute and its 15 values are kept in the database,
so the change is reversible; its values were not copied, because 6 of them
contradict the product's own name.

## Manufacturer navigation

`ViewModel\BrandNavigation` takes an `attributeCode` (default `brand`).
`ViewModel\ManufacturerNavigation` (virtual type, `etc/di.xml`) is the same
class for the `manufacturer` attribute, used by the homepage manufacturer strip.
