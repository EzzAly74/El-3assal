<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Spartrak\Rfq\Model\Cart\QuotedLine;

/**
 * Puts the quantity lock (Model\Cart\QuotedLine) on quoted lines that were
 * already in open carts before the lock existed.
 *
 * Each such line gets its quotation line's quantity in `spartrak_rfq_qty`. A
 * line whose quantity was changed in the cart meanwhile — the reported case:
 * 100 quoted, then changed in the dropdown at the same unit price — goes back
 * to the quoted quantity, and its cart is flagged `trigger_recollect` so
 * Quote::_afterLoad() re-totals it on the next load. Only active carts; orders
 * already placed are history and stay as they are.
 */
class LockQuotedCartLines implements DataPatchInterface
{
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
        $connection = $this->moduleDataSetup->getConnection();
        $quoteItem = $this->moduleDataSetup->getTable('quote_item');
        $quote = $this->moduleDataSetup->getTable('quote');

        $lines = $connection->fetchAll(
            $connection->select()
                ->from(['qi' => $quoteItem], ['item_id', 'quote_id', 'qty'])
                ->join(
                    ['ri' => $this->moduleDataSetup->getTable('spartrak_rfq_item')],
                    'ri.item_id = qi.spartrak_rfq_item_id',
                    ['quoted_qty' => 'ri.qty']
                )
                ->join(['q' => $quote], 'q.entity_id = qi.quote_id', [])
                ->where('q.is_active = ?', 1)
                ->where('qi.parent_item_id IS NULL')
                ->where('ri.qty > 0')
        );

        if ($lines === []) {
            return $this;
        }

        $connection->beginTransaction();
        try {
            $changedQuotes = [];
            foreach ($lines as $line) {
                $quoted = (float) $line['quoted_qty'];
                $bind = [QuotedLine::QTY_FIELD => $quoted];

                if (abs((float) $line['qty'] - $quoted) >= 0.00005) {
                    $bind['qty'] = $quoted;
                    $changedQuotes[(int) $line['quote_id']] = true;
                }

                $connection->update($quoteItem, $bind, ['item_id = ?' => (int) $line['item_id']]);
            }

            if ($changedQuotes !== []) {
                $connection->update(
                    $quote,
                    ['trigger_recollect' => 1],
                    ['entity_id IN (?)' => array_keys($changedQuotes)]
                );
            }

            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }

        return $this;
    }
}
