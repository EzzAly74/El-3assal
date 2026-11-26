<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Product;

use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Catalog\Model\Product;
use Spartrak\DataTransfer\Model\AdminLanguage;
use Spartrak\DataTransfer\Model\Config;
use Spartrak\DataTransfer\Model\Photo\PhotoRows;

/**
 * The columns of the product sheet — ONE definition, read by both the export
 * and the import, so the two cannot disagree about what a column means.
 *
 * Each column: [
 *   'code'      => the column name in Magento's product import format
 *                  (status is `product_online`, special_from_date is
 *                  `special_price_from_date` — Magento's own field map),
 *   'attribute' => the EAV attribute code, or null for a non-attribute column,
 *   'kind'      => text | number | date | select | multiselect | status |
 *                  categories | image (one file) | images (a list of files) |
 *                  info (exported to be read, ignored on import),
 *   'label'     => the header, in the admin's language,
 * ]
 *
 * THE HEADER CARRIES ITS CODE: "اسم المنتج [name]". The label is what an
 * Arabic-reading admin needs; the bracketed code is what makes the column
 * unambiguous on the way back in, whatever language the sheet was exported
 * in or whoever re-labels it (see Importer::resolveHeader()).
 *
 * TWO SHAPES.
 *   Default scope (no store filter on the grid): identity, the configured
 *     attributes, images, categories, stock. Values are the store-independent
 *     (admin) ones. Images are the four Magento image roles, the extra
 *     gallery images and the alt text, as stored paths (see Photo\PhotoRows).
 *     Categories are a list of ids, with their name paths beside them for
 *     reading (see CategoryLinks for why ids).
 *   One store view (the grid filtered to, say, the Arabic store): sku,
 *     store_view_code, and only the configured attributes whose scope is
 *     STORE VIEW — the values that can actually differ per store, such as
 *     the Arabic name and description. Price, stock and the like are not
 *     store-view values and are deliberately absent, so a store sheet can
 *     never overwrite a global value by accident.
 */
class ColumnSet
{
    /** Magento's own import names for attributes whose code differs. */
    private const IMPORT_NAMES = [
        'status' => 'product_online',
        'special_from_date' => 'special_price_from_date',
        'special_to_date' => 'special_price_to_date',
        'news_from_date' => 'new_from_date',
        'news_to_date' => 'new_to_date',
    ];

    /**
     * Attributes the business requires on EVERY product sheet (2026-10-19:
     * Item Code and Model are "the two essential columns"; Item Code 2 was
     * added the same day), placed straight after the identity columns and
     * independent of the admin's multiselect. `item_code` / `item_code_2` are
     * created by Spartrak_Catalog's AddItemCodeAttribute / AddItemCode2Attribute;
     * a code whose attribute does not exist yet is skipped like any other.
     *
     * Not a change to the multiselect's default in etc/config.xml: a store
     * whose admin ever saved that page carries the old list in
     * core_config_data, which a default cannot reach, and an essential column
     * must not be one an admin can untick. The configured list is merged after
     * these and de-duplicated, because the importer refuses a sheet that
     * repeats a column. A store-view sheet still only takes store-view-scoped
     * attributes, by the same rule as every other column.
     *
     * Brand, Model and Manufacturer (2026-11-24): the three vocabularies the
     * storefront navigates by — the header and home brand strip, the part
     * finder, the brand -> model links, the manufacturer strip — so every
     * sheet carries them, as the options' admin labels. Brand is next to Model
     * because the importer checks the pair (Spartrak_Catalog's
     * ProductRowValidator).
     */
    private const REQUIRED_ATTRIBUTES = ['item_code', 'item_code_2', 'brand', 'model', 'manufacturer'];

    /**
     * Attributes the business has retired: never exported, even when an
     * admin's saved column list still names them, and read-only on import, so
     * a sheet exported before the retirement still imports — the column is
     * simply ignored. `part_manufacturer` (2026-11-24) duplicated
     * `manufacturer`; see Spartrak_Catalog's RetirePartManufacturer.
     */
    private const RETIRED_ATTRIBUTES = ['part_manufacturer'];

    public const CATEGORY_IDS = 'category_ids';

    public const CATEGORY_NAMES = 'category_names';

    public function __construct(
        private readonly EavConfig $eavConfig,
        private readonly Config $config,
        private readonly AdminLanguage $language
    ) {
    }

    /**
     * @return array<int, array{code: string, attribute: ?string, kind: string, label: string}>
     */
    public function forExport(?int $storeId): array
    {
        $columns = [$this->column('sku', null, 'text', __('SKU'))];

        if ($storeId !== null) {
            $columns[] = $this->column('store_view_code', null, 'text', __('Store view code'));
        } else {
            $columns[] = $this->column('attribute_set_code', null, 'text', __('Attribute set'));
            $columns[] = $this->column('product_type', null, 'text', __('Product type'));
        }

        $codes = array_diff(
            array_unique(array_merge(self::REQUIRED_ATTRIBUTES, $this->config->getProductAttributes())),
            self::RETIRED_ATTRIBUTES
        );

        foreach ($codes as $code) {
            $attribute = $this->attribute($code);

            // Yes/No: the import wants a TRANSLATED "Yes"/"No", which an
            // Arabic sheet cannot round-trip (see Source\ProductAttributes).
            if ($attribute === null || $attribute->getFrontendInput() === 'boolean') {
                continue;
            }

            if ($storeId !== null && !$attribute->isScopeStore()) {
                continue;
            }

            $kind = $this->kind($attribute);
            $label = $this->attributeLabel($attribute);

            if ($kind === 'status') {
                $label .= ' ' . __('(1 = enabled, 2 = disabled)');
            }

            $columns[] = $this->column(self::IMPORT_NAMES[$code] ?? $code, $code, $kind, $label);
        }

        if ($storeId === null) {
            $columns[] = $this->column(PhotoRows::MAIN, 'image', 'image', __('Main image'));
            $columns[] = $this->column(PhotoRows::SMALL, 'small_image', 'image', __('Small image'));
            $columns[] = $this->column(PhotoRows::THUMBNAIL, 'thumbnail', 'image', __('Thumbnail'));
            $columns[] = $this->column(PhotoRows::SWATCH, 'swatch_image', 'image', __('Swatch image'));
            $columns[] = $this->column(PhotoRows::MORE, null, 'images', __('More images'));
            $columns[] = $this->column(PhotoRows::ALT, 'image_label', 'text', __('Image alt text'));
            $columns[] = $this->column(self::CATEGORY_IDS, null, 'categories', __('Category IDs'));
            $columns[] = $this->column(self::CATEGORY_NAMES, null, 'info', __('Categories (for reading, not imported)'));
            $columns[] = $this->column('qty', null, 'number', __('Quantity'));
            $columns[] = $this->column('is_in_stock', null, 'number', __('In stock (1 = yes, 0 = no)'));
        }

        return $columns;
    }

    /**
     * Every column the importer recognises, keyed by import code — the union
     * of both shapes, so a sheet of either kind maps.
     *
     * @return array<string, array{code: string, attribute: ?string, kind: string, label: string}>
     */
    public function forImport(): array
    {
        $byCode = [];

        foreach (array_merge($this->forExport(null), $this->forExport(0)) as $column) {
            $byCode[$column['code']] = $column;
        }

        foreach (self::RETIRED_ATTRIBUTES as $code) {
            $attribute = $this->attribute($code);

            if ($attribute !== null && !isset($byCode[$code])) {
                $byCode[$code] = $this->column($code, $code, 'info', $this->attributeLabel($attribute));
            }
        }

        return $byCode;
    }

    /**
     * Every label a column may carry in a sheet, in either language, for a
     * header that lost its bracketed code.
     *
     * @return array<string, string> normalised label => import code
     */
    public function labelIndex(): array
    {
        /*
         * One label can belong to two columns. Live case, 2026-11-24: Magento's
         * own `manufacturer` is labelled "Manufacturer", and so is the English
         * store label of `part_manufacturer` (الشركة المصنعة). A plain
         * last-one-wins map sent a "Manufacturer" header to part_manufacturer.
         *
         * So each name a header can match has a rank, and the strongest claim
         * wins: the column's own code, then its sheet label, then the
         * attribute's admin label, then a store-view label. Two DIFFERENT
         * columns with the same claim at the same rank are ambiguous and the
         * name is dropped — the header is then refused with a message, and the
         * bracketed code ("Manufacturer [manufacturer]") always resolves it.
         */
        $claims = [];

        foreach ($this->forImport() as $column) {
            $this->claim($claims, $column['code'], $column['code'], 4);
            $this->claim($claims, $column['label'], $column['code'], 3);

            if ($column['attribute'] !== null && ($attribute = $this->attribute($column['attribute'])) !== null) {
                $this->claim($claims, (string) $attribute->getFrontendLabel(), $column['code'], 2);

                foreach ($attribute->getStoreLabels() as $label) {
                    $this->claim($claims, (string) $label, $column['code'], 1);
                }
            }
        }

        $index = [];

        foreach ($claims as $name => [, $code]) {
            if ($code !== null) {
                $index[$name] = $code;
            }
        }

        unset($index['']);

        return $index;
    }

    /**
     * @param array<string, array{0: int, 1: ?string}> $claims name => [rank, code, or null when ambiguous]
     */
    private function claim(array &$claims, string $name, string $code, int $rank): void
    {
        $name = self::normaliseLabel($name);
        $current = $claims[$name] ?? null;

        if ($current === null || $rank > $current[0]) {
            $claims[$name] = [$rank, $code];
        } elseif ($rank === $current[0] && $current[1] !== $code) {
            $claims[$name] = [$rank, null];
        }
    }

    /**
     * @param array{code: string, label: string} $column
     */
    public static function header(array $column): string
    {
        return $column['label'] . ' [' . $column['code'] . ']';
    }

    public static function normaliseLabel(string $label): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $label)));
    }

    public function attribute(string $code): ?Attribute
    {
        $attribute = $this->eavConfig->getAttribute(Product::ENTITY, $code);

        return $attribute instanceof Attribute && $attribute->getId() ? $attribute : null;
    }

    /**
     * Status is its own kind: the import reads `product_online` as "1 means
     * enabled, anything else means DISABLED" — an option label such as
     * "Enabled" would disable the product — so it travels as 1 / 2.
     */
    private function kind(Attribute $attribute): string
    {
        if ($attribute->getAttributeCode() === 'status') {
            return 'status';
        }

        return match ((string) $attribute->getFrontendInput()) {
            'price', 'weight' => 'number',
            'date', 'datetime' => 'date',
            'select', 'boolean' => 'select',
            'multiselect' => 'multiselect',
            default => $attribute->getBackendType() === 'decimal' ? 'number' : 'text',
        };
    }

    /**
     * The attribute's label in the admin's language: the Arabic store view's
     * own label for an Arabic admin, the default label otherwise.
     */
    private function attributeLabel(Attribute $attribute): string
    {
        $label = (string) $attribute->getFrontendLabel();

        if ($this->language->isArabic() && ($storeId = $this->language->arabicStoreId()) !== null) {
            $labels = $attribute->getStoreLabels();
            $label = trim((string) ($labels[$storeId] ?? '')) ?: $label;
        }

        return $label !== '' ? $label : $attribute->getAttributeCode();
    }

    /**
     * @return array{code: string, attribute: ?string, kind: string, label: string}
     */
    private function column(string $code, ?string $attribute, string $kind, string|\Stringable $label): array
    {
        return ['code' => $code, 'attribute' => $attribute, 'kind' => $kind, 'label' => (string) $label];
    }
}
