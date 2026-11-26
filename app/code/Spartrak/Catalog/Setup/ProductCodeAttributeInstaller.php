<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Setup;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Spartrak\Catalog\Model\Product\Attribute\Backend\ItemCode;

/**
 * Creates a product CODE attribute — Item Code, Item Code 2 — with the one set
 * of rules the business gave for them (2026-10-19, revised 2026-10-20):
 *
 *   text / varchar   a code, never arithmetic; may carry letters and dashes
 *   global           one product, one code, in every store view
 *   not unique       several products may share a code, and a search for it
 *                    lists them all (Patch\Data\AllowSharedItemCodes turned
 *                    is_unique off where the first version had set it)
 *   is_required      per attribute (Item Code yes, Item Code 2 no); when on,
 *                    core enforces it in the admin form and the repository
 *   is_searchable    found from the header search, at SKU's search weight —
 *                    prefix matching is etc/search_request.xml's job
 *   grid flags       a column, filter and keyword target in the product grid
 *
 * Shared by the patches that create such attributes, so two codes cannot end
 * up with two different rule sets. Idempotent: an existing attribute is
 * updated rather than recreated, set attachment is a no-op when already
 * attached, labels are rewritten.
 *
 * SCHEMA ONLY. Values are catalogue data, loaded through the product sheet
 * import, which validates every one of them; nothing is generated here.
 */
class ProductCodeAttributeInstaller
{
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EavSetupFactory $eavSetupFactory,
        private readonly ProductAttributePlacement $placement
    ) {
    }

    public function install(
        string $code,
        string $adminLabel,
        string $arabicLabel,
        string $englishLabel,
        int $sortOrder,
        bool $required = true
    ): void {
        $eavSetup = $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);
        $entityTypeId = (int) $eavSetup->getEntityTypeId(Product::ENTITY);

        if (!$eavSetup->getAttributeId(Product::ENTITY, $code)) {
            $eavSetup->addAttribute(Product::ENTITY, $code, [
                'type' => 'varchar',
                'input' => 'text',
                'backend' => ItemCode::class,
                'label' => $adminLabel,
                'required' => $required,
                'unique' => false,
                'user_defined' => true,
                'visible' => true,
                'searchable' => true,
                'visible_in_advanced_search' => true,
                'filterable' => false,
                'comparable' => false,
                'visible_on_front' => false,
                'used_in_product_listing' => false,
                'is_used_in_grid' => true,
                'is_visible_in_grid' => true,
                'is_filterable_in_grid' => true,
                'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
                'group' => 'Product Details',
                'sort_order' => $sortOrder,
            ]);
        }

        $attributeId = (int) $eavSetup->getAttributeId(Product::ENTITY, $code);

        if (!$attributeId) {
            return;
        }

        $fields = [
            'backend_model' => ItemCode::class,
            'frontend_input' => 'text',
            'is_required' => (int) $required,
            'is_unique' => 0,
            'is_global' => ScopedAttributeInterface::SCOPE_GLOBAL,
            'is_searchable' => 1,
            'is_used_in_grid' => 1,
            'is_visible_in_grid' => 1,
            'is_filterable_in_grid' => 1,
        ];

        // Copied, not chosen: an identifier the shopper types should rank as
        // the other identifier (SKU) does, however the merchant tunes weights.
        $skuWeight = (int) $eavSetup->getAttribute(Product::ENTITY, 'sku', 'search_weight');

        if ($skuWeight > 0) {
            $fields['search_weight'] = $skuWeight;
        }

        // Re-asserted on an existing attribute too, so an earlier hand-made
        // one ends up with the same rules as a fresh one.
        foreach ($fields as $field => $value) {
            $eavSetup->updateAttribute(Product::ENTITY, $code, $field, $value);
        }

        $this->placement->attachToEveryAttributeSet($eavSetup, $entityTypeId, $attributeId, $sortOrder);
        $this->placement->writeStoreLabels($attributeId, $arabicLabel, $englishLabel);
    }
}
