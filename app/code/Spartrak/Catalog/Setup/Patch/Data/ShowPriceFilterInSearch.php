<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Setup\Patch\Data;

use Magento\Catalog\Api\Data\EavAttributeInterface;
use Magento\Catalog\Model\Product;
use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * The SECOND gate on a search-results filter — the one MirrorFiltersIntoSearch
 * did not know about.
 *
 * ===========================================================================
 * THE REPORTED DEFECT
 * ===========================================================================
 * "after adding filter attributes, it renders in search ok but only price
 * filter now not rendered in search page."
 *
 * Measured on the live store after that patch ran:
 *
 *     /ar/catalog/category/view/id/11/   السعر, ماركة, الموديل, القطر,
 *                                        المنشأ, الشركة المصنعة, المقاس,
 *                                        عدد السلندرات
 *     /ar/catalogsearch/result/?q=فورد   ماركة, القطر, المنشأ,
 *                                        الشركة المصنعة, المقاس, عدد السلندرات
 *
 * Every attribute crossed over. Price did not — and not merely visually:
 * `&price=0-500` on that search URL returns the same 457 products as without
 * it, so the filter is not being ignored by the template, it is not in the
 * layer at all.
 *
 * ===========================================================================
 * WHY — TWO GATES, NOT ONE
 * ===========================================================================
 * The two filter lists are NOT the same query with one flag swapped, which is
 * what the first patch assumed. Read side by side:
 *
 *   Layer\Category\FilterableAttributeList::_prepareAttributeCollection()
 *       $collection->addIsFilterableFilter();
 *
 *   Layer\Search\FilterableAttributeList::_prepareAttributeCollection()
 *       $collection->addIsFilterableInSearchFilter()
 *                  ->addVisibleFilter();          <-- the extra one
 *
 * and in Catalog\Model\ResourceModel\Product\Attribute\Collection:
 *
 *       addIsFilterableFilter()          additional_table.is_filterable        > 0
 *       addIsFilterableInSearchFilter()  additional_table.is_filterable_in_search > 0
 *       addVisibleFilter()               additional_table.is_visible           = 1
 *
 * So a search facet needs `is_filterable_in_search > 0` AND `is_visible = 1`.
 * The category facet needs neither. `price` on this install satisfies
 * `is_filterable` (it is on every category page) and now satisfies
 * `is_filterable_in_search` (the first patch set it), so `is_visible` is the
 * one left — and it is the only condition that separates price from the six
 * attributes that did cross over.
 *
 * ===========================================================================
 * WHY THIS IS A SECOND CLASS AND NOT AN EDIT TO THE FIRST
 * ===========================================================================
 * Magento records applied patches by class name in `patch_list`. Editing
 * MirrorFiltersIntoSearch would fix a fresh install and change nothing on the
 * server where it has already run — which is exactly the environment with the
 * defect. A new patch is the only thing that executes there.
 *
 * It is written to stand alone rather than to assume the first one ran: it
 * asserts BOTH flags, so it is complete on a fresh install too, and it is
 * idempotent, so running it after the first one is a no-op for everything the
 * first one already fixed.
 *
 * ===========================================================================
 * WHAT `is_visible` ACTUALLY CONTROLS, AND WHY SETTING IT IS SAFE
 * ===========================================================================
 * `catalog_eav_attribute.is_visible` is "show this attribute in the admin
 * product form" — it is read by Catalog\Ui\DataProvider\Product\Form\Modifier
 * \Eav, which calls the same addVisibleFilter(). It is 1 by default for every
 * attribute EavSetup creates, and this only ever raises it, never lowers it.
 *
 * The blast radius is bounded by the WHERE clause: an attribute is touched
 * only if a merchandiser has ALREADY marked it filterable in layered
 * navigation. An attribute somebody filters the storefront by is one they
 * need to be able to edit on a product, so making it visible in the form is
 * coherent rather than incidental — and for `price`, which the form has
 * always rendered through its own price-type branch in that modifier, it
 * changes nothing an admin can see.
 *
 * ===========================================================================
 * AFTER DEPLOYING
 * ===========================================================================
 * `cache:flush`. The search request — and therefore which aggregations the
 * engine is asked for — is built by CatalogSearch\Model\Search\RequestGenerator
 * and cached under the `config` type. No reindex: this changes the QUERY, not
 * the documents.
 */
class ShowPriceFilterInSearch implements DataPatchInterface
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
         * Both columns in one statement, over the same set: every product
         * attribute a merchandiser has made filterable in the category nav.
         *
         * The OR in the WHERE is what makes this repairable rather than
         * merely idempotent — it matches a row that is missing EITHER flag,
         * so it fixes an attribute the first patch half-corrected as readily
         * as one it never saw. A row that already has both matches nothing
         * and is not written.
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
            ->where('cea.is_filterable_in_search = ? OR cea.is_visible <> 1', 0);

        $attributeIds = $connection->fetchCol($select);

        if ($attributeIds === []) {
            return $this;
        }

        $connection->update(
            $table,
            [
                EavAttributeInterface::IS_FILTERABLE_IN_SEARCH => 1,
                'is_visible' => 1,
            ],
            ['attribute_id IN (?)' => $attributeIds]
        );

        return $this;
    }

    /**
     * @inheritDoc
     *
     * After the patch whose gap this closes, so on a fresh install the two run
     * in the order they were written and this one finds nothing left to do.
     */
    public static function getDependencies(): array
    {
        return [
            MirrorFiltersIntoSearch::class,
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
