<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Checkout\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Repairs the orders placed before Plugin\Quote\CarryFieldsetToOrderAddress:
 * core's quote → order address converter dropped these columns on every
 * order (see that plugin), while the quote address kept them. Each order
 * address is linked to its quote address by core's own `quote_address_id`,
 * so the lost values are copied back from there.
 *
 * Only where the order's value is empty (COALESCE): a destination a
 * dispatcher has since recorded, or a snapshot that
 * Observer\CompletePickupSnapshotOnPlacement rebuilt, is never overwritten.
 * A quote Magento has already purged has nothing to copy; that order stays
 * as it is, and its history note (NoteCustomDepotOnOrder) still names the
 * depot.
 */
class BackfillOrderAddressFieldset implements DataPatchInterface
{
    /** The fieldset columns core's converter dropped, present on both tables. */
    private const COLUMNS = [
        'spartrak_pickup_type',
        'spartrak_pickup_id',
        'spartrak_pickup_name',
        'spartrak_pickup_address',
        'spartrak_pickup_custom',
        'additional_phone',
    ];

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup
    ) {
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }

    public function apply(): self
    {
        $this->moduleDataSetup->startSetup();

        $connection = $this->moduleDataSetup->getConnection();
        $orderTable = $this->moduleDataSetup->getTable('sales_order_address');
        $quoteTable = $this->moduleDataSetup->getTable('quote_address');
        $orderColumns = $connection->describeTable($orderTable);
        $quoteColumns = $connection->describeTable($quoteTable);
        $set = [];

        foreach (self::COLUMNS as $column) {
            if (isset($orderColumns[$column], $quoteColumns[$column])) {
                // spartrak_pickup_custom is NOT NULL DEFAULT 0, so "empty" is 0.
                $set[] = $column === 'spartrak_pickup_custom'
                    ? "o.$column = GREATEST(o.$column, q.$column)"
                    : "o.$column = COALESCE(NULLIF(o.$column, ''), q.$column)";
            }
        }

        if ($set !== []) {
            $connection->query(sprintf(
                'UPDATE %s AS o INNER JOIN %s AS q ON q.address_id = o.quote_address_id SET %s',
                $connection->quoteIdentifier($orderTable),
                $connection->quoteIdentifier($quoteTable),
                implode(', ', $set)
            ));
        }

        $this->moduleDataSetup->endSetup();

        return $this;
    }
}
