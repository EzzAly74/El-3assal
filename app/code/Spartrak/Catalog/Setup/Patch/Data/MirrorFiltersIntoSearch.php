<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Setup\Patch\Data;

use Magento\Catalog\Api\Data\ProductAttributeInterface;
use Magento\Catalog\Model\Product;
use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Every filter the CATEGORY sidebar offers is offered on the SEARCH RESULTS
 * sidebar too.
 *
 * ===========================================================================
 * THE REPORTED DEFECT
 * ===========================================================================
 * "no filters in search page — i can't filter with price or attributes as in
 * category page."
 *
 * Measured on the live store, 2026-09-21:
 *
 *     /ar/catalog/category/view/id/11/          السعر , ماركة
 *     /ar/catalogsearch/result/?q=فورد          ماركة
 *
 * The price facet — the single most-used filter on a 8,900-SKU parts
 * catalogue — simply does not exist on the search route.
 *
 * ===========================================================================
 * WHY, AND WHY IT IS A DATA FIX RATHER THAN A CODE ONE
 * ===========================================================================
 * Magento keeps TWO independent flags per product attribute:
 *
 *     is_filterable             the CATEGORY layered nav
 *     is_filterable_in_search   the SEARCH RESULTS layered nav
 *
 * and both halves of the feature read the second one on the search route:
 *
 *   Magento\Catalog\Model\Layer\Search\FilterableAttributeList
 *       ::_prepareAttributeCollection() calls addIsFilterableInSearchFilter(),
 *       so the SIDEBAR only builds filters for attributes carrying it;
 *   Magento\CatalogSearch\Model\Search\RequestGenerator::generate()
 *       generates `quick_search_container`'s dynamic buckets from
 *       EavAttributeInterface::IS_FILTERABLE_IN_SEARCH, so the ENGINE only
 *       aggregates those attributes.
 *
 * `price` ships from Magento\Catalog\Setup\CategorySetup with
 * `'filterable' => true` and nothing at all for the search flag — so on a
 * stock install the price facet is category-only by default, on every
 * Magento 2 store. It is not something this project switched off.
 *
 * That means no plugin can fix it on its own: forcing the attribute into the
 * sidebar's list would draw a filter the engine returned no buckets for, i.e.
 * a heading with no options. The flag has to be true in the DATABASE for the
 * two halves to agree, which makes this a data patch — the same reasoning
 * AddSpecFilterAttributes sets out for the five specification filters, and the
 * same mechanism.
 *
 * `quick_search_container` already declares a static `price_bucket`
 * (module-catalog-search/etc/search_request.xml), so the price facet needs
 * nothing beyond the flag.
 *
 * ===========================================================================
 * MIRRORED, NOT ENUMERATED
 * ===========================================================================
 * The patch does not carry a list of attribute codes. It reads whichever
 * attributes are filterable in a category TODAY — on this catalogue that is
 * `price`, `brand` and the five specification attributes — and gives each of
 * them the search flag. A merchant who has already tuned the category sidebar
 * gets the same sidebar on search without anybody transcribing their choices
 * into a constant that would be stale on the next environment.
 *
 * `is_filterable` is a smallint with three meanings (0 = no, 1 = filterable
 * with results, 2 = filterable without results), so the test is `> 0` rather
 * than `=== 1`.
 *
 * ===========================================================================
 * WHAT IT DELIBERATELY DOES NOT DO
 * ===========================================================================
 * It does not keep the two flags in sync forever. Magento separates them on
 * purpose and an admin may later want a facet on one route and not the other;
 * an observer forcing them equal would silently overrule that choice every
 * save. This aligns the two once, for the catalogue as it stands, and leaves
 * Stores > Attributes > "Use in Search Results Layered Navigation" as the
 * place where the answer is changed from then on.
 *
 * ===========================================================================
 * AFTER DEPLOYING
 * ===========================================================================
 * RequestGenerator's output is cached under the `config` cache type and the
 * search request is what tells the engine which aggregations to return, so the
 * new facets appear once `cache:flush` has run — `setup:upgrade` does that as
 * part of its own run. No reindex is required: the flag changes the QUERY, not
 * the documents.
 */
class MirrorFiltersIntoSearch implements DataPatchInterface
{
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EavSetupFactory $eavSetupFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function apply(): self
    {
        /** @var EavSetup $eavSetup */
        $eavSetup = $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);

        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('catalog_eav_attribute');
        $entityTypeId = (int) $eavSetup->getEntityTypeId(Product::ENTITY);

        /*
         * One UPDATE joined to eav_attribute rather than a load-modify-save
         * loop over attribute models: this is two boolean columns on a handful
         * of rows, and loading each attribute would fire its save events —
         * which on a product attribute means an indexer invalidation apiece.
         *
         * `is_filterable_in_search = 0` in the WHERE clause keeps the write
         * idempotent: a re-run matches nothing and touches nothing.
         */
        $select = $connection->select()
            ->from(['cea' => $table], ['attribute_id'])
            ->join(
                ['ea' => $this->moduleDataSetup->getTable('eav_attribute')],
                'ea.attribute_id = cea.attribute_id',
                []
            )
            ->where('ea.entity_type_id = ?', $entityTypeId)
            ->where('cea.is_filterable > ?', 0)
            ->where('cea.is_filterable_in_search = ?', 0);

        $attributeIds = $connection->fetchCol($select);

        if ($attributeIds === []) {
            return $this;
        }

        $connection->update(
            $table,
            [ProductAttributeInterface::IS_FILTERABLE_IN_SEARCH => 1],
            ['attribute_id IN (?)' => $attributeIds]
        );

        return $this;
    }

    /**
     * @inheritDoc
     *
     * After the specification filters, so the five attributes that patch
     * creates are already flagged filterable and are therefore included in the
     * mirror rather than being missed by a run that happened first.
     */
    public static function getDependencies(): array
    {
        return [
            AddSpecFilterAttributes::class,
        ];
    }

    /**
     * @inheritDoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
