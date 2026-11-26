<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Product;

/**
 * A business rule the product sheet must satisfy beyond Magento's own import
 * validation — registered from the module that owns the rule, through the
 * Importer's `rowValidators` DI argument, so this module never has to know
 * the rule exists.
 *
 * Called once per import with every row that will actually be written (the
 * unchanged rows are already gone), before anything is written. Any error
 * blocks the whole sheet, like every other error the importer reports.
 */
interface RowValidatorInterface
{
    /**
     * @param array<int, array{0: int, 1: array<string, string>}> $rows
     *        [sheet row number (0 for a photos-only row), import code => cell value]
     * @param array<int, array<string, array{0: string, 1: string}>> $changes
     *        per row, index for index: import code => [stored value, new value]
     * @param array<string, int> $productIds lower-cased SKU => id, existing products only
     * @return string[] errors, each naming its sheet row
     */
    public function validate(array $rows, array $changes, array $productIds): array;
}
