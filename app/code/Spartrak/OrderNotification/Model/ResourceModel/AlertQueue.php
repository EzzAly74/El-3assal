<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\OrderNotification\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;

/**
 * The spartrak_order_alert outbox (see etc/db_schema.xml).
 */
class AlertQueue
{
    public const TABLE = 'spartrak_order_alert';

    public const STATUS_PENDING = 0;

    public const STATUS_SENT = 1;

    public const STATUS_FAILED = 2;

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * Queues an order. INSERT IGNORE on the order id, so queueing the same
     * order twice is a no-op rather than a second email.
     */
    public function enqueue(int $orderId): void
    {
        $connection = $this->resource->getConnection('sales');
        $connection->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE, 'sales'),
            ['order_id' => $orderId, 'status' => self::STATUS_PENDING],
            ['order_id']
        );
    }

    /**
     * @return int[] oldest pending order ids that still have attempts left
     */
    public function pending(int $limit, int $maxAttempts): array
    {
        $connection = $this->resource->getConnection('sales');

        return array_map('intval', $connection->fetchCol(
            $connection->select()
                ->from($this->resource->getTableName(self::TABLE, 'sales'), ['order_id'])
                ->where('status = ?', self::STATUS_PENDING)
                ->where('attempts < ?', $maxAttempts)
                ->order('created_at ASC')
                ->limit($limit)
        ));
    }

    /**
     * Counts an attempt BEFORE the send, so a crash mid-send still uses one
     * up and a poisoned order cannot be retried for ever.
     */
    public function startAttempt(int $orderId): int
    {
        $connection = $this->resource->getConnection('sales');
        $table = $this->resource->getTableName(self::TABLE, 'sales');

        $connection->update(
            $table,
            ['attempts' => new \Zend_Db_Expr('attempts + 1')],
            ['order_id = ?' => $orderId]
        );

        return (int) $connection->fetchOne(
            $connection->select()->from($table, ['attempts'])->where('order_id = ?', $orderId)
        );
    }

    public function markSent(int $orderId): void
    {
        $connection = $this->resource->getConnection('sales');
        $connection->update(
            $this->resource->getTableName(self::TABLE, 'sales'),
            ['status' => self::STATUS_SENT, 'sent_at' => new \Zend_Db_Expr('CURRENT_TIMESTAMP'), 'last_error' => null],
            ['order_id = ?' => $orderId]
        );
    }

    public function markError(int $orderId, string $error, bool $final): void
    {
        $connection = $this->resource->getConnection('sales');
        $connection->update(
            $this->resource->getTableName(self::TABLE, 'sales'),
            [
                'status' => $final ? self::STATUS_FAILED : self::STATUS_PENDING,
                'last_error' => mb_substr($error, 0, 2000),
            ],
            ['order_id = ?' => $orderId]
        );
    }
}
