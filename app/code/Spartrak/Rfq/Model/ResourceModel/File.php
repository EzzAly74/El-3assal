<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;

/**
 * spartrak_rfq_file rows: the customer's Excel (type `request`) and the
 * quotation PDF the sales team attaches (type `quotation`). One current file
 * per type and request.
 */
class File
{
    public const TABLE = 'spartrak_rfq_file';
    public const TYPE_REQUEST = 'request';
    public const TYPE_QUOTATION = 'quotation';

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * @param array{type: string, original_name: string, file_path: string, mime_type: string, file_size: int} $row
     */
    public function add(int $requestId, array $row): int
    {
        $connection = $this->resource->getConnection();
        $connection->insert($this->table(), ['request_id' => $requestId] + $row);

        return (int) $connection->lastInsertId($this->table());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(int $fileId): ?array
    {
        $connection = $this->resource->getConnection();
        $row = $connection->fetchRow(
            $connection->select()->from($this->table())->where('file_id = ?', $fileId)
        );

        return $row ?: null;
    }

    /**
     * @return array<string, array<string, mixed>> type => newest file of that type
     */
    public function forRequest(int $requestId): array
    {
        $connection = $this->resource->getConnection();
        $rows = $connection->fetchAll(
            $connection->select()->from($this->table())
                ->where('request_id = ?', $requestId)
                ->order('file_id ASC')
        );

        $byType = [];
        foreach ($rows as $row) {
            $byType[(string) $row['type']] = $row;
        }

        return $byType;
    }

    public function delete(int $fileId): void
    {
        $this->resource->getConnection()->delete($this->table(), ['file_id = ?' => $fileId]);
    }

    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }
}
