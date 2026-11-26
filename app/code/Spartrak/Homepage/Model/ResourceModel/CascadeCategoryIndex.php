<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Homepage\Model\ResourceModel;

use Magento\Catalog\Model\Indexer\Category\Product\TableMaintainer;
use Magento\Framework\App\ResourceConnection;

/**
 * Which of a set of categories hold at least one product with the chosen
 * brand / model — so once a shopper has picked Brand and Model, the finder's
 * Part Type, Subassembly and Part Name lists only offer categories that lead
 * somewhere. The finder's no-dead-ends guarantee, kept now that the category
 * levels come AFTER Brand and Model.
 *
 * ONE QUERY per level: the store's category-product index (which for an anchor
 * category already includes its descendants' products) joined to Magento's
 * EAV filter index once per chosen attribute, both on their primary-key
 * prefixes. The EAV index only holds enabled, visible products, so status and
 * visibility are inherited, not restated (see CascadeModelIndex).
 */
class CascadeCategoryIndex
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly TableMaintainer $categoryIndexTables
    ) {
    }

    /**
     * @param int[] $categoryIds candidates (one level of the tree)
     * @param array<int, int> $filters attribute id => option id, every one must hold
     * @return int[] the candidates that have a matching product
     */
    public function filterCategoryIds(int $storeId, array $categoryIds, array $filters): array
    {
        $categoryIds = array_values(array_unique(array_map('intval', $categoryIds)));
        $filters = array_filter($filters, static fn (int $value, int $attributeId): bool => $value > 0 && $attributeId > 0, ARRAY_FILTER_USE_BOTH);

        if ($categoryIds === [] || $filters === []) {
            return $categoryIds;
        }

        $connection = $this->resource->getConnection();
        $eavTable = $this->resource->getTableName('catalog_product_index_eav');

        $select = $connection->select()
            ->distinct()
            ->from(['category' => $this->categoryIndexTables->getMainTable($storeId)], ['category_id'])
            ->where('category.category_id IN (?)', $categoryIds)
            ->where('category.store_id = ?', $storeId);

        $alias = 0;

        foreach ($filters as $attributeId => $optionId) {
            $table = 'filter' . $alias;
            $alias++;
            $select->join(
                [$table => $eavTable],
                $connection->quoteInto($table . '.entity_id = category.product_id AND ' . $table . '.store_id = ?', $storeId)
                . $connection->quoteInto(' AND ' . $table . '.attribute_id = ?', $attributeId)
                . $connection->quoteInto(' AND ' . $table . '.value = ?', $optionId),
                []
            );
        }

        return array_map('intval', $connection->fetchCol($select));
    }
}
