<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;

/**
 * Rows of `spartrak_b2b_application_event`.
 *
 * A row table with no entity behaviour (no load/save lifecycle, no events of
 * its own), so it is plain SQL through ResourceConnection rather than an
 * AbstractModel that would only ever be inserted.
 */
class ApplicationEvent
{
    public const TABLE = 'spartrak_b2b_application_event';

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    public function insert(int $customerId, string $event, string $createdAt): void
    {
        $this->resource->getConnection()->insert(
            $this->resource->getTableName(self::TABLE),
            ['customer_id' => $customerId, 'event' => $event, 'created_at' => $createdAt]
        );
    }

    /**
     * Oldest first, ties broken by id so two events stamped in the same
     * second keep the order they happened in.
     *
     * @return array<int, array{event: string, created_at: string}>
     */
    public function forCustomer(int $customerId): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE), ['event', 'created_at'])
            ->where('customer_id = ?', $customerId)
            ->order(['created_at ASC', 'event_id ASC']);

        return array_map(
            static fn (array $row): array => ['event' => (string) $row['event'], 'created_at' => (string) $row['created_at']],
            $connection->fetchAll($select)
        );
    }

    public function deleteForCustomer(int $customerId): void
    {
        $this->resource->getConnection()->delete(
            $this->resource->getTableName(self::TABLE),
            ['customer_id = ?' => $customerId]
        );
    }
}
