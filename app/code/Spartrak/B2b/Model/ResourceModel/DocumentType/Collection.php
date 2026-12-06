<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\ResourceModel\DocumentType;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Spartrak\B2b\Model\DocumentType as DocumentTypeModel;
use Spartrak\B2b\Model\ResourceModel\DocumentType as DocumentTypeResource;

class Collection extends AbstractCollection
{
    /** @var string */
    protected $_idFieldName = 'type_id';

    protected function _construct(): void
    {
        $this->_init(DocumentTypeModel::class, DocumentTypeResource::class);
    }

    /**
     * Active types in display order. Served by the
     * (is_active, sort_order) index.
     */
    public function addActiveFilter(): self
    {
        $this->addFieldToFilter('is_active', 1);
        $this->setOrder('sort_order', self::SORT_ORDER_ASC);
        $this->setOrder('type_id', self::SORT_ORDER_ASC);

        return $this;
    }
}
