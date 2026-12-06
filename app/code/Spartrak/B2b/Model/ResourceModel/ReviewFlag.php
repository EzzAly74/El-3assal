<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;

/**
 * Rows of `spartrak_b2b_review_flag`. Plain SQL, for the same reason as
 * ApplicationEvent: the rows are replaced as a set and never edited one by one.
 */
class ReviewFlag
{
    public const TABLE = 'spartrak_b2b_review_flag';

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * Replace the customer's flags with this set, atomically: a reader never
     * sees half of the old rejection and half of the new one.
     *
     * @param array<int, array{target: string, code: string, message: string}> $flags
     */
    public function replace(int $customerId, array $flags, string $createdAt): void
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);

        $connection->beginTransaction();

        try {
            $connection->delete($table, ['customer_id = ?' => $customerId]);

            $rows = [];
            foreach ($flags as $flag) {
                $rows[] = [
                    'customer_id' => $customerId,
                    'target' => $flag['target'],
                    'code' => $flag['code'],
                    'message' => $flag['message'],
                    'created_at' => $createdAt,
                ];
            }

            if ($rows !== []) {
                $connection->insertMultiple($table, $rows);
            }

            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();

            throw $e;
        }
    }

    /**
     * @return array<int, array{target: string, code: string, message: string, created_at: string}>
     */
    public function forCustomer(int $customerId): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE), ['target', 'code', 'message', 'created_at'])
            ->where('customer_id = ?', $customerId)
            ->order('flag_id ASC');

        return array_map(
            static fn (array $row): array => [
                'target' => (string) $row['target'],
                'code' => (string) $row['code'],
                'message' => (string) $row['message'],
                'created_at' => (string) $row['created_at'],
            ],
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
