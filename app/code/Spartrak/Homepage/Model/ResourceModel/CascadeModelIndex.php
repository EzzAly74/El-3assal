<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Homepage\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;

/**
 * Which `model` options actually have products behind them, for the finder's
 * Model dropdown.
 *
 * ===========================================================================
 * WHY THE EAV INDEX, NOT THE PRODUCT TABLES
 * ===========================================================================
 * `catalog_product_index_eav` is the table Magento's own "Product EAV" indexer
 * (catalog_product_attribute) builds for FILTERABLE select attributes, and it
 * already holds exactly the rows a shopper is allowed to see: one per enabled,
 * visible product per store, with configurable children rolled up to their
 * parent. Reading it means this query inherits status, visibility and website
 * assignment instead of restating them — so the Model dropdown can never offer
 * a model whose only products are disabled or unassigned.
 *
 * `brand` is a filterable select and `model` a filterable MULTISELECT
 * (Spartrak_Catalog's AddPartSpecAttributes, then AllowManyModelsPerProduct),
 * so both are in it.
 *
 * ===========================================================================
 * MANY MODELS PER PRODUCT NEEDED NO CHANGE HERE, AND THAT IS NOT LUCK
 * ===========================================================================
 * Magento indexes a multiselect ONE ROW PER OPTION — `Catalog\Model\
 * ResourceModel\Product\Indexer\Eav\Source::_prepareMultiselectIndex()` splits
 * the stored "12,13" and writes a row for each — which is the same shape a
 * select produces, only more of them. So a part that fits the 80 and the 1104
 * is simply found under both, by the query below exactly as it stands, and the
 * brand join still means what it meant: that product, of that brand.
 *
 * THE DEPENDENCY WORTH KNOWING. That split only happens for an attribute whose
 * `backend_type` is `text`; the indexer tests it by name. If `model` ever goes
 * back to being stored anywhere else, this query silently returns nothing for
 * it rather than failing, and the finder's Model list quietly empties.
 *
 * ===========================================================================
 * BRAND FIRST, THEN THE BRAND'S LINKED MODELS (2026-11-24)
 * ===========================================================================
 * Brand is now the finder's FIRST field and Model the second, so this no
 * longer narrows by category — the category levels come after Model and are
 * narrowed by it instead (CascadeCategoryIndex).
 *
 * $onlyModelIds is the brand's linked models (Spartrak_Catalog's brand ->
 * model links, resolved by the caller). Passed as a bound IN() list rather than
 * joined, so this module never reads another module's table; the list is a
 * brand's worth of ids, a few dozen at most.
 *
 * Returns option ids only. Labels and their order belong to the attribute's
 * option table and are resolved, and cached, by Model\Cascade\ModelOptions.
 */
class CascadeModelIndex
{
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * @param int $brandOptionId 0 = any brand
     * @param int[] $onlyModelIds restrict to these models; [] = no restriction
     * @return int[] distinct `model` option ids
     */
    public function getOptionIds(
        int $storeId,
        int $modelAttributeId,
        int $brandAttributeId,
        int $brandOptionId,
        array $onlyModelIds = []
    ): array {
        $connection = $this->resource->getConnection();
        $eavTable = $this->resource->getTableName('catalog_product_index_eav');

        $select = $connection->select()
            ->distinct()
            ->from(['model' => $eavTable], ['value'])
            ->where('model.attribute_id = ?', $modelAttributeId)
            ->where('model.store_id = ?', $storeId);

        if ($onlyModelIds !== []) {
            $select->where('model.value IN (?)', array_map('intval', $onlyModelIds));
        }

        if ($brandOptionId > 0 && $brandAttributeId > 0) {
            $select->join(
                ['brand' => $eavTable],
                'brand.entity_id = model.entity_id AND brand.store_id = model.store_id',
                []
            )
                ->where('brand.attribute_id = ?', $brandAttributeId)
                ->where('brand.value = ?', $brandOptionId);
        }

        return array_map('intval', $connection->fetchCol($select));
    }
}
