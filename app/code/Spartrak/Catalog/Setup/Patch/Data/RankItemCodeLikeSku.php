<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Setup\Patch\Data;

use Magento\Catalog\Model\Product;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Item Code ranks in the header search as SKU does.
 *
 * AddItemCodeAttribute made `item_code` searchable at core's default weight
 * of 1, below the product name. A shopper who types a code is looking for the
 * products that carry it, and they should lead the suggestions and the results — the
 * same reasoning core applies to SKU, which it weights above the name.
 *
 * The weight is COPIED from `sku` rather than chosen here, so the two
 * identifier fields stay level with each other however the merchant tunes
 * search weights. Partial (prefix) matching is etc/search_request.xml's job.
 *
 * Needs a catalogsearch_fulltext reindex to take effect, like any change of
 * search weight.
 */
class RankItemCodeLikeSku implements DataPatchInterface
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
        $eavSetup = $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);

        if (!$eavSetup->getAttributeId(Product::ENTITY, AddItemCodeAttribute::CODE)) {
            return $this;
        }

        $skuWeight = (int) $eavSetup->getAttribute(Product::ENTITY, 'sku', 'search_weight');

        if ($skuWeight > 0) {
            $eavSetup->updateAttribute(Product::ENTITY, AddItemCodeAttribute::CODE, 'search_weight', $skuWeight);
        }

        $eavSetup->updateAttribute(Product::ENTITY, AddItemCodeAttribute::CODE, 'is_searchable', 1);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public static function getDependencies(): array
    {
        return [AddItemCodeAttribute::class];
    }

    /**
     * @inheritDoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
