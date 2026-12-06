<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\ResourceModel\Item;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Spartrak\Rfq\Model\Item;
use Spartrak\Rfq\Model\ResourceModel\Item as ItemResource;

class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'item_id';

    protected function _construct(): void
    {
        $this->_init(Item::class, ItemResource::class);
    }

    public function forRequest(int $requestId): self
    {
        $this->addFieldToFilter('request_id', ['eq' => $requestId]);
        $this->setOrder('sort_order', self::SORT_ORDER_ASC);
        $this->setOrder('item_id', self::SORT_ORDER_ASC);

        return $this;
    }
}
