# Spartrak_Catalog

Catalog extensions for the storefront: specification attributes, item codes,
search tuning, category hero/promo, brand navigation, SVG swatches — and the
**brand → model relation** described here.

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

### Where it applies

| Surface | Effect |
|---|---|
| Part finder (homepage + category quick search) | Model lists the brand's linked models that have products (Spartrak_Homepage `Model\Cascade\ModelOptions`). |
| Excel product import | Rows creating a product or changing Brand/Model must pair a linked model with one of its brands (`Model\BrandModel\ProductRowValidator`). |
| Admin product form | Same rule on save, when brand or model changes (`Observer\ValidateBrandModelPair`, adminhtml only). |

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
