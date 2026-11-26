<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\ResourceModel\Entity\Attribute\Set\CollectionFactory as SetCollectionFactory;
use Magento\Framework\App\ResourceConnection;
use Spartrak\DataTransfer\Model\AdminLanguage;
use Spartrak\DataTransfer\Model\Photo\PhotoRows;

/**
 * A product's sheet values as they are stored NOW — the one reader of them.
 *
 * The export writes these values into the sheet, and the import compares an
 * uploaded row against them to skip what did not change (RowComparator). So
 * "the value in the sheet" and "the value in Magento" are always produced by
 * the same code, and the comparison is like for like.
 *
 * Values are in the form Magento's product import reads back:
 *   - select / multiselect: the option's ADMIN label (multiselect joined with
 *     ","), which is what the import resolves options by;
 *   - dates: Y-m-d; status: 1 or 2; prices, weights and qty: numbers;
 *   - categories: ascending ids joined with ",", and their name paths, one
 *     per line, in the admin's language (CategoryLinks);
 *   - images: stored paths ("/0/0/0001.jpg") — the role images, and the
 *     other gallery images joined with "," (GalleryLinks).
 *
 * One collection load and one stock query per batch of ids, never one per
 * product.
 */
class ProductValues
{
    private const NO_SELECTION = 'no_selection';

    /** @var array<string, array<string, string>> attribute code => option id => admin label */
    private array $optionLabels = [];

    /** @var array<int, string>|null attribute set id => name */
    private ?array $attributeSets = null;

    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly SetCollectionFactory $setCollectionFactory,
        private readonly ResourceConnection $resource,
        private readonly ColumnSet $columnSet,
        private readonly EavConfig $eavConfig,
        private readonly CategoryLinks $categoryLinks,
        private readonly AdminLanguage $language,
        private readonly GalleryLinks $galleryLinks
    ) {
    }

    /**
     * @param int[] $productIds one batch
     * @param array<int, array{code: string, attribute: ?string, kind: string, label: string}> $columns
     * @param int|null $storeId a store view, or null for default-scope values
     * @return array<int, array<string, string|int|float|null>> product id => [column code => value], in SKU order
     */
    public function forProducts(array $productIds, array $columns, ?int $storeId, string $storeCode = ''): array
    {
        if ($productIds === []) {
            return [];
        }

        $stock = $storeId === null ? $this->stock($productIds) : [];
        $codes = array_column($columns, 'code');
        $categories = in_array(ColumnSet::CATEGORY_IDS, $codes, true)
            ? $this->categoryLinks->forProducts($productIds)
            : [];
        $galleries = in_array(PhotoRows::MORE, $codes, true)
            ? $this->galleryLinks->forProducts($productIds)
            : [];
        $collection = $this->collectionFactory->create()
            ->addIdFilter($productIds)
            ->setStoreId($storeId ?? 0)
            ->addAttributeToSelect(array_filter(array_column($columns, 'attribute')))
            ->setOrder('sku', 'ASC');

        $rows = [];

        foreach ($collection as $product) {
            $id = (int) $product->getId();
            $row = [];

            foreach ($columns as $column) {
                $row[$column['code']] = match ($column['code']) {
                    'sku' => (string) $product->getSku(),
                    'store_view_code' => $storeCode,
                    'attribute_set_code' => $this->attributeSetNames()[(int) $product->getAttributeSetId()] ?? '',
                    'product_type' => (string) $product->getTypeId(),
                    'qty' => isset($stock[$id]) ? (float) $stock[$id]['qty'] : null,
                    'is_in_stock' => isset($stock[$id]) ? (int) $stock[$id]['is_in_stock'] : null,
                    ColumnSet::CATEGORY_IDS => isset($categories[$id]) ? implode(',', $categories[$id]) : null,
                    ColumnSet::CATEGORY_NAMES => isset($categories[$id]) ? $this->categoryNames($categories[$id]) : null,
                    PhotoRows::MORE => null,
                    default => $this->value($column, $product->getData((string) $column['attribute'])),
                };
            }

            // The extra images: the gallery minus the role images, which have
            // their own columns.
            if (array_key_exists(PhotoRows::MORE, $row)) {
                $extras = array_diff($galleries[$id] ?? [], array_filter(array_map(
                    static fn (string $code): string => (string) ($row[$code] ?? ''),
                    PhotoRows::ROLES
                )));
                $row[PhotoRows::MORE] = $extras === [] ? null : implode(',', array_values(array_unique($extras)));
            }

            $rows[$id] = $row;
        }

        $collection->clear();

        return $rows;
    }

    /**
     * @param array{code: string, attribute: ?string, kind: string, label: string} $column
     */
    private function value(array $column, mixed $raw): string|int|float|null
    {
        if ($raw === null || $raw === '' || $raw === false) {
            return null;
        }

        return match ($column['kind']) {
            'number' => is_numeric($raw) ? (float) $raw : (string) $raw,
            'date' => substr((string) $raw, 0, 10),
            'status' => (int) $raw,
            // Magento's "no image chosen" marker is not a file.
            'image' => $raw === self::NO_SELECTION ? null : (string) $raw,
            'select' => $this->optionLabel((string) $column['attribute'], (string) $raw),
            'multiselect' => implode(',', array_map(
                fn (string $id): string => $this->optionLabel((string) $column['attribute'], $id),
                array_filter(explode(',', (string) $raw), 'strlen')
            )),
            default => (string) $raw,
        };
    }

    /**
     * @param int[] $categoryIds
     */
    private function categoryNames(array $categoryIds): string
    {
        $storeId = $this->language->isArabic() ? $this->language->arabicStoreId() : null;

        return implode("\n", array_map(
            fn (int $id): string => $this->categoryLinks->namePath($id, $storeId),
            $categoryIds
        ));
    }

    private function optionLabel(string $attributeCode, string $optionId): string
    {
        if (!isset($this->optionLabels[$attributeCode])) {
            $this->optionLabels[$attributeCode] = [];
            $attribute = $this->columnSet->attribute($attributeCode);

            if ($attribute instanceof Attribute && $attribute->usesSource()) {
                // Admin (store 0) labels — what the import matches options by.
                foreach ($attribute->setStoreId(0)->getSource()->getAllOptions(false, true) as $option) {
                    if (!is_array($option['value'] ?? null)) {
                        $this->optionLabels[$attributeCode][(string) $option['value']] = (string) $option['label'];
                    }
                }
            }
        }

        return $this->optionLabels[$attributeCode][$optionId] ?? $optionId;
    }

    /**
     * @return array<int, string> attribute set id => name (the import's attribute_set_code)
     */
    private function attributeSetNames(): array
    {
        if ($this->attributeSets === null) {
            $this->attributeSets = [];
            $entityTypeId = (int) $this->eavConfig->getEntityType(Product::ENTITY)->getId();

            foreach ($this->setCollectionFactory->create()->setEntityTypeFilter($entityTypeId) as $set) {
                $this->attributeSets[(int) $set->getId()] = (string) $set->getAttributeSetName();
            }
        }

        return $this->attributeSets;
    }

    /**
     * Quantity and stock status, one query per batch.
     *
     * @param int[] $productIds
     * @return array<int, array{qty: string, is_in_stock: string}>
     */
    private function stock(array $productIds): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName('cataloginventory_stock_item'), ['product_id', 'qty', 'is_in_stock'])
            ->where('product_id IN (?)', $productIds)
            ->where('stock_id = ?', 1);

        $stock = [];

        foreach ($connection->fetchAll($select) as $row) {
            $stock[(int) $row['product_id']] = ['qty' => (string) $row['qty'], 'is_in_stock' => (string) $row['is_in_stock']];
        }

        return $stock;
    }
}
