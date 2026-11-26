<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Setup\Patch\Data;

use Magento\Framework\Setup\Patch\DataPatchInterface;
use Spartrak\Catalog\Setup\ProductCodeAttributeInstaller;

/**
 * `item_code_2` — Item Code 2 / كود الصنف 2 (business decision, 2026-10-19).
 *
 * A second product code with Item Code's rules — shareable, searchable from the
 * header, always on the product sheet — created by the same
 * Setup\ProductCodeAttributeInstaller, with ONE difference: it is OPTIONAL.
 * Only Item Code is mandatory (business decision).
 *
 * NO VALUES SHIP WITH IT. The business named no source for them, so every
 * product starts without one and may stay without one: a blank Item Code 2
 * blocks neither the admin form nor a product-sheet import.
 */
class AddItemCode2Attribute implements DataPatchInterface
{
    public const CODE = 'item_code_2';

    /**
     * Directly after Item Code (200).
     */
    private const SORT_ORDER = 205;

    public function __construct(
        private readonly ProductCodeAttributeInstaller $installer
    ) {
    }

    /**
     * @inheritDoc
     */
    public function apply(): self
    {
        $this->installer->install(
            self::CODE,
            'Item Code 2',
            'كود الصنف 2',
            'Item Code 2',
            self::SORT_ORDER,
            false
        );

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
