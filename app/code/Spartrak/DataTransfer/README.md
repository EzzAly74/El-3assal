# Spartrak_DataTransfer

Excel (.xlsx) in and out of the admin. Arabic-first, no third-party library.

## What it adds

| Where | What |
|---|---|
| Catalog > Products > Actions > **Export to Excel** | The selected products (or all matching the grid's filters) as an .xlsx for bulk editing. Synchronous, so it downloads immediately with no cron or queue involved. |
| System > Data Transfer > **Excel Export** | Every product (default values, or one store view's own texts), and orders filtered by date range, status and store view. The order sheet is the same detailed one described below. Downloads immediately. |
| System > Data Transfer > **Excel Product Import** | Drop the edited sheet, product photos, or both. **Check** previews every change (old → new, with photo thumbnails) and runs every validation; **Apply** imports through **Magento's own product import** (validation, error report, indexers, Import History). It's all or nothing: one bad row or photo and nothing is imported, and every problem is listed with its sheet row or SKU. |
| Sales > Orders > Export > **Excel (order details)** | Replaces core's "Excel XML" with an .xlsx of **one row per ordered item**. Each row carries the order, customer, fulfilment (delivery / branch / depot / customer-added depot), payment and product (SKU, name, brand, qty, prices). |
| Stores > Configuration > Catalog > Catalog > **Excel product sheet** | Which product attributes the sheet carries. |

## Arabic

- **Encoding:** .xlsx is UTF-8 XML, so Arabic never turns into mojibake (unlike CSV without a BOM).
- **Admin language:** an admin whose interface locale is Arabic gets right-to-left sheets and Arabic headers. Attribute headers use the Arabic store view's own labels.
- **Headers:** headers read `Label [code]`. The bracketed code is what import matches on, so Arabic and English sheets import identically. A bare code, or a known label in either language, also works.
- **Numbers and dates:** cells typed with Arabic-Indic digits (`١٢٥٠٫٥`) are normalised. Dates Excel stored as serial numbers are converted. Text columns are never touched.
- **Store views:** filter the product grid to a store view (e.g. the Arabic one) before exporting to edit that store's own values (names, descriptions, meta). Only store-view-scoped attributes are included then, so global values like price cannot be overwritten from a store sheet.

## Rules of the sheet

- `sku` is the key. Add/Update behaviour: a new SKU creates a product, which needs `attribute_set_code` and `product_type`, both present on the default sheet.
- An empty cell leaves the value unchanged; `__EMPTY__VALUE__` clears it.
- **Item Code (`item_code`), Item Code 2 (`item_code_2`), Brand (`brand`), Model (`model`) and Manufacturer (`manufacturer`) are always columns** of the default sheet (business requirements 2026-10-19 and 2026-11-24), independent of the admin multiselect — see `ColumnSet::REQUIRED_ATTRIBUTES`. Values are the options' admin labels. They are global, so a store-view sheet does not carry them.
- **Part Manufacturer (`part_manufacturer`) is retired** (2026-11-24): it duplicated Manufacturer. It is no longer exported, even if the admin's column list names it; a sheet that still has the column imports with that column ignored (`ColumnSet::RETIRED_ATTRIBUTES`).
- **A cell Magento would drop is an error.** Magento's import only writes attributes that belong to the row's attribute set and silently ignores the rest. Any changed cell for an attribute outside the set is refused, naming the attribute and the set (`Model\Product\AttributeSetGuard`). Spartrak_Catalog's `AttachBrandModelManufacturerToEverySet` puts Brand, Model and Manufacturer in every set.
- **The Brand and Model cells hold LISTS.** Both are multiselects (Spartrak_Catalog `AllowManyModelsPerProduct`, `AllowManyBrandsPerProduct`): one SKU fits several machines, sometimes across several makes, so the cells read `فيات,بركنز` and `80,1104`. **The separator is a comma — Magento's own — and only a comma.** The old `نصر / بركنز` spelling is not a list to the importer; a row still using it names a brand that does not exist and is refused, which is deliberate: it makes the old data visible instead of letting it through. Each cell is the product's **complete** list; Magento does not merge multiselects, so an empty cell keeps the stored list and a filled one replaces it. Order and case do not matter — a re-uploaded export compares as unchanged (`Model\Product\RowComparator`).
- **Brand and Model must agree.** Every model in the cell must belong to **at least one** of the row's brands, per Catalog > Inventory > Brands & Models; the row is refused, naming each model that does not and the brands it does belong to. Only rows that create a product or change its Brand or Model are checked, so legacy pairs never block an unrelated edit. A model with no links is unconstrained. The rule is Spartrak_Catalog's (`Model\BrandModel\ProductRowValidator`), plugged in through the importer's `rowValidators` argument (`Model\Product\RowValidatorInterface`); it reads the whole sheet's models in one query.
- Item Code is **required** (Spartrak_Catalog `AddItemCodeAttribute`). Core's import rejects a row whose Item Code cell is **blank** — so until a product has a code, a sheet that edits that product fails. Fill the code, or remove the row.
- Item Code 2 is **optional** (`AddItemCode2Attribute`): a blank cell is fine. It ships with no values.
- Neither code is unique (`AllowSharedItemCodes`, 2026-10-20): several products may carry the same code, and a header search for it lists all of them.
- Status is `1` (enabled) or `2` (disabled). `Enabled` / `Disabled` and `yes` / `no` from older sheets are also accepted. Anything else is a row error. Magento's import would save any other value, or an empty cell, as **disabled**. An empty status keeps the product's current status, and a new product is created enabled.

- Select / multiselect values are the options' admin labels. Multiselect values are joined with `,`.
- Yes/No attributes are not offered. Their import value is a translated "Yes"/"No", which an Arabic sheet cannot round-trip.

## Photos

- **Uploading the same photos again changes nothing.** A photo is compared by content with the product's stored photo of the same name (`Model/Photo/IdenticalPhotos.php`: name match, then file size, then a hash, each file read at most once), so re-uploading a whole kit previews as 0 changes and applies in no time.
- **A ZIP is welcome.** Dropped on the page, it is opened in the browser (`view/adminhtml/web/js/zip-entries.js`, native `DecompressionStream`, no library) and its files go through the same per-file upload and server checks as loose files. The server never unzips anything, so a ZIP adds no server attack surface and no upload-size limit. Folders inside it are flattened; `__MACOSX/` and hidden files are skipped; encrypted, ZIP64 (>4 GB) and duplicate-name entries are reported.
- **Naming is the matching.** `0001.jpg` is SKU 0001's main photo; `0001-2.jpg`, `0001-3.jpg` (or `0001_2.jpg`, `0001_3.jpg`) are its other photos, in that order. Two photos with the same number (`0001-2.jpg` and `0001_2.jpg`) are refused, never one silently dropped. Photos alone (no sheet) are fine: each matched product gets a row of its own.
- **All four Magento image roles.** The main photo fills Main image (`base_image`), Small image, Thumbnail and Swatch image, except a role that deliberately has its own picture. The sheet's columns can set any role to another photo; **More images** is the complete list of extra photos (delete a path to remove that photo, `__EMPTY__VALUE__` removes them all); a replaced main photo is removed.
- **Alt text.** Left empty, the storefront uses the product's name in the shopper's store language (Magento's `Helper\Image::getLabel()`); **Image alt text** overrides it.
- **Sizes come from the store, not from code.** Photos above Stores > Configuration > Advanced > System > *Images Upload Configuration* are scaled down to it (the same limit the product form applies); photos below the largest size the storefront theme renders (`etc/view.xml`) are flagged as blurry.
- **Formats.** JPG, PNG, WebP (Magento's import gets WebP from `Spartrak_MediaWebp`).
- **Fast, and light on the storefront.** Photos and categories are written by this module in bulk (`Model/Photo/ProductPhotoWriter.php`, `Model/Product/CategoryLinks.php`), never through Magento's import. A row that changes only photos or categories skips Magento's import entirely (no attribute validation, URL rewrites or price reindex), so thousands of image-only rows take seconds. Each photo is stored once (`Model/Photo/PhotoStore.php`) however many products show it, so the storefront also resizes it once. Every product still gets its own gallery row, so removing a photo from one product never removes it from the others. Photos are in no index: only those products' page cache is refreshed. Category changes are reindexed.
- Rules in `Model/Photo/PhotoRows.php` (unit-tested, no I/O); catalogue lookups in `PhotoMerger`; gallery removal in `Model/Product/GalleryLinks.php`.

### Upload security

| Threat | Defence |
|---|---|
| Another admin's or a forged batch | Batch id is 32 random hex chars, pattern-checked; stored under the signed-in admin's user id |
| Path traversal / odd names | Photo names must match `^[A-Za-z0-9][A-Za-z0-9._-]{0,99}\.(jpe?g|png|webp)$`: no folders, no hidden files, no double extensions |
| A script or other file renamed `.jpg` | Its bytes must be a JPEG, PNG or WebP image (`getimagesize`), and it must decode with Magento's image adapter |
| A real photo under the wrong extension (a JPEG saved as `.png`, as phones and chat apps do) | Accepted with a note, and stored under its true extension (`PhotoRules::storedName()`), so every resized copy is served with the right Content-Type. The admin's name still matches the sheet and the SKU |
| Decompression bomb | The header's pixel count is checked against PHP's free memory **before** decoding |
| Direct web access before Apply | Batches live under `var/`, never `pub/`; deleted when applied, and by cron after a day |
| CSRF / unauthorised use | POST only, admin secret key + form key (Magento's BackendValidator), ACL `Spartrak_DataTransfer::product_excel` |
| XSS via file names or messages | The page sets every name and message with `textContent`; admin messages are escaped by Magento |
| Leaking server paths | Decode and server errors are logged; the admin sees a plain message |
| Two admins applying at once | Magento's lock (`LockManagerInterface`, database-backed): one import at a time, the other is told to wait; released even when an import fails |
| A file over PHP's upload limits | Reported with the server's actual limits, not a generic error |

### Mistakes an admin can make, and what happens

| Mistake | Result |
|---|---|
| Same SKU twice in one sheet (same scope) | Refused, naming both rows |
| Photos on a store-view sheet | Refused for that row: a product has one set of photos |
| A photo named in the sheet but not uploaded, or another product's image path | Refused for that row (`PhotoRows`) |
| A photo matching no product | Refused, naming the photo |
| A product deleted between Check and Apply | Skipped, no crash |
| Photos or categories failing after the product data was saved | Reported as exactly that; each writer is one transaction, so nothing is half-written, and uploading the same files again finishes the job without duplicates |
| Closing the page or a dropped connection mid-upload | Each photo is its own request and is retried; an unfinished batch is deleted by cron after a day |

## Only changed rows are imported

Each sheet row is compared with the product as it is stored now. Rows that change nothing are not sent to Magento's import at all. The comparison uses `Model/Product/ProductValues.php`, the same reader the export uses, so a re-uploaded export compares like for like, and `Model/Product/RowComparator.php`.

Exporting the whole catalogue to edit a few prices therefore validates, writes and reindexes only those few products. The admin message reports how many rows were skipped as unchanged.

## Indexing after an import

Any product import, whether this module's Excel import or core's System > Data Transfer > Import, reindexes **only the products it wrote** as soon as it finishes. It uses `reindexList` with ids in chunks of 1000, then cleans those products' page-cache tags. Category pages and search show the new price and name with no manual `indexer:reindex`.

This happens in **both** indexer modes. With *Update by Schedule* (the 2.4.7+ default), the import would otherwise wait for cron to drain the changelog, or never appear if cron is late or stopped. Cron still re-applies the same rows later; that is cheap and idempotent. See `Model/Import/ImportedProductReindexer.php`.

## Notes

- Files are written under `var/spartrak_datatransfer/` and deleted once streamed. They are never placed in `pub/`.
- ACL: `Spartrak_DataTransfer::product_excel` (under Products) and `Spartrak_DataTransfer::order_excel` (under Sales > Orders > Actions).
- Core's System > Data Transfer > Export is asynchronous: it needs cron running the `exportProcessor` consumer. This module's exports do not.
