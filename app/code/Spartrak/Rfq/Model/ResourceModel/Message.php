<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;

/**
 * The «الملاحظات» timeline rows (D3–D5). Append-only, read per request; a
 * model per row would buy nothing.
 */
class Message
{
    public const TABLE = 'spartrak_rfq_message';

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    public function add(int $requestId, string $author, string $kind, string $body): void
    {
        $this->resource->getConnection()->insert($this->resource->getTableName(self::TABLE), [
            'request_id' => $requestId,
            'author' => $author,
            'kind' => $kind,
            'body' => $body,
        ]);
    }

    /**
     * @return array<int, array{author: string, kind: string, body: string, created_at: string}>
     */
    public function forRequest(int $requestId): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE), ['author', 'kind', 'body', 'created_at'])
            ->where('request_id = ?', $requestId)
            ->order(['created_at ASC', 'message_id ASC']);

        /** @var array<int, array{author: string, kind: string, body: string, created_at: string}> $rows */
        $rows = $connection->fetchAll($select);

        return $rows;
    }
}
