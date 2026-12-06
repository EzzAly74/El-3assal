<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class Item extends AbstractDb
{
    public const TABLE = 'spartrak_rfq_item';

    protected function _construct(): void
    {
        $this->_init(self::TABLE, 'item_id');
    }

    /**
     * Replace a request's lines in one transaction: the admin saves the whole
     * priced list at once, so a half-written list must never be visible.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    public function replaceForRequest(int $requestId, array $rows): void
    {
        $connection = $this->getConnection();
        $connection->beginTransaction();

        try {
            $connection->delete($this->getMainTable(), ['request_id = ?' => $requestId]);

            if ($rows !== []) {
                $connection->insertMultiple($this->getMainTable(), array_map(
                    static fn (array $row): array => ['request_id' => $requestId] + $row,
                    $rows
                ));
            }

            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }
}
