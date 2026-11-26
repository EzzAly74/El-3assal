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
 * Item Code and Item Code 2 may be shared by several products (business
 * decision, 2026-10-20).
 *
 * The first version made both `is_unique`, so core refused a code another
 * product already had — in the admin form, ProductRepository::save() and the
 * product sheet import (UniqueAttributeValidator). One part number can cover
 * several catalogue items, and a search for it must list every one of them.
 *
 * Turning the flag off is the whole change on the data side: the search index
 * never depended on it, and a code shared by several products is found for
 * each of them already. Required stays as it is — Item Code mandatory, Item
 * Code 2 optional.
 *
 * Takes effect once the EAV attribute cache is rebuilt (setup:upgrade cleans
 * it). No reindex needed.
 */
class AllowSharedItemCodes implements DataPatchInterface
{
    private const CODES = [AddItemCodeAttribute::CODE, AddItemCode2Attribute::CODE];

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

        foreach (self::CODES as $code) {
            if ($eavSetup->getAttributeId(Product::ENTITY, $code)) {
                $eavSetup->updateAttribute(Product::ENTITY, $code, 'is_unique', 0);
            }
        }

        return $this;
    }

    /**
     * @inheritDoc
     */
    public static function getDependencies(): array
    {
        return [AddItemCodeAttribute::class, AddItemCode2Attribute::class];
    }

    /**
     * @inheritDoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
