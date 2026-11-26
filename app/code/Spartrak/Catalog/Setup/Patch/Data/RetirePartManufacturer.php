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
 * Takes `part_manufacturer` (الشركة المصنعة) off the storefront: one
 * manufacturer attribute, not two.
 *
 * ===========================================================================
 * WHY (business decision, 2026-11-24)
 * ===========================================================================
 * The store had two attributes meaning the same thing:
 *
 *   manufacturer       Magento's own, a Visual Swatch with the manufacturers'
 *                      logos; drives the homepage "تصفح حسب المصنع" strip and
 *                      now carries the catalogue's manufacturer data (684
 *                      products, imported from the product sheet).
 *   part_manufacturer  AddPartSpecAttributes' filter from the supplier sheet;
 *                      15 products had a value.
 *
 * Both labelled "Manufacturer" in English, so shoppers could see two filters
 * for one fact and a sheet header could land in the wrong one. `manufacturer`
 * is kept.
 *
 * ===========================================================================
 * SWITCHED OFF, NOT DELETED
 * ===========================================================================
 * Only the storefront flags change: no layered-navigation filter (category or
 * search), not searchable, not on the product page, not loaded for listings.
 * The attribute, its options and its 15 values stay in the database, so this
 * is reversible from Stores > Attributes and loses nothing. Its values are NOT
 * copied into `manufacturer`: 6 of the 15 contradict the product's own name,
 * and which one is right is a merchandising call, not a migration's.
 *
 * The product Excel sheet stops exporting the column; old sheets that still
 * have it import with the column ignored (Spartrak_DataTransfer ColumnSet).
 */
class RetirePartManufacturer implements DataPatchInterface
{
    private const ATTRIBUTE = 'part_manufacturer';

    private const STOREFRONT_FLAGS = [
        'is_filterable' => 0,
        ProductAttributeInterface::IS_FILTERABLE_IN_SEARCH => 0,
        'is_searchable' => 0,
        'is_visible_on_front' => 0,
        'used_in_product_listing' => 0,
    ];

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EavSetupFactory $eavSetupFactory
    ) {
    }

    public function apply(): self
    {
        /** @var EavSetup $eavSetup */
        $eavSetup = $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);

        if (!$eavSetup->getAttributeId(Product::ENTITY, self::ATTRIBUTE)) {
            return $this;
        }

        // updateAttribute() writes the real column names (see
        // AddPartSpecAttributes for why addAttribute()'s array would not).
        foreach (self::STOREFRONT_FLAGS as $flag => $value) {
            $eavSetup->updateAttribute(Product::ENTITY, self::ATTRIBUTE, $flag, $value);
        }

        return $this;
    }

    /**
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [AddPartSpecAttributes::class, MirrorFiltersIntoSearch::class];
    }

    /**
     * @return string[]
     */
    public function getAliases(): array
    {
        return [];
    }
}
