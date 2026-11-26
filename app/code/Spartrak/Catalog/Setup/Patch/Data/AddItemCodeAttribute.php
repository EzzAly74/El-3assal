<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Setup\Patch\Data;

use Magento\Framework\Setup\Patch\DataPatchInterface;
use Spartrak\Catalog\Setup\ProductCodeAttributeInstaller;

/**
 * `item_code` — Item Code / كود الصنف (business decision, 2026-10-19).
 *
 * Its own attribute, independent of the SKU (the ERP's Inventory ID) and of
 * the barcode. Required, searchable, and always on the product sheet
 * (Spartrak\DataTransfer\Model\Product\ColumnSet); several products may share
 * one code (AllowSharedItemCodes). The rules themselves are in
 * Setup\ProductCodeAttributeInstaller, shared with AddItemCode2Attribute.
 *
 * Values come from column B of the client's item template, loaded through the
 * product sheet import; products whose column B is blank have no code until
 * the client supplies one.
 */
class AddItemCodeAttribute implements DataPatchInterface
{
    public const CODE = 'item_code';

    /**
     * After `model` (190) in the spec block AddPartSpecAttributes opened.
     */
    private const SORT_ORDER = 200;

    public function __construct(
        private readonly ProductCodeAttributeInstaller $installer
    ) {
    }

    /**
     * @inheritDoc
     */
    public function apply(): self
    {
        $this->installer->install(self::CODE, 'Item Code', 'كود الصنف', 'Item Code', self::SORT_ORDER);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public static function getDependencies(): array
    {
        return [AddPartSpecAttributes::class];
    }

    /**
     * @inheritDoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
