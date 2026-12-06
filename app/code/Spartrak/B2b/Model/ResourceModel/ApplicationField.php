<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * spartrak_b2b_application_field, keyed by the field code (not an
 * auto-increment id): the three rows are seeded and only ever edited.
 */
class ApplicationField extends AbstractDb
{
    public const TABLE = 'spartrak_b2b_application_field';

    /**
     * The key is a code the seed patch writes, not a generated id.
     *
     * @var bool
     */
    protected $_isPkAutoIncrement = false;

    protected function _construct(): void
    {
        $this->_init(self::TABLE, 'code');
    }

    /**
     * Every row in display order, keyed by code. One query; FieldRequirements
     * keeps the result for the request.
     *
     * @return array<string, array<string, mixed>>
     */
    public function rows(): array
    {
        $connection = $this->getConnection();
        $rows = $connection->fetchAll(
            $connection->select()
                ->from($this->getMainTable())
                ->order(['sort_order ASC', 'code ASC'])
        );

        $byCode = [];
        foreach ($rows as $row) {
            $byCode[(string) $row['code']] = $row;
        }

        return $byCode;
    }
}
