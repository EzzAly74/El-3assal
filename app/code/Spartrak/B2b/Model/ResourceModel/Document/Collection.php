<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\ResourceModel\Document;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Spartrak\B2b\Model\Document as DocumentModel;
use Spartrak\B2b\Model\ResourceModel\Document as DocumentResource;

class Collection extends AbstractCollection
{
    /** @var string */
    protected $_idFieldName = 'document_id';

    protected function _construct(): void
    {
        $this->_init(DocumentModel::class, DocumentResource::class);
    }

    /**
     * Served by the (customer_id, type_code) index.
     */
    public function addCustomerFilter(int $customerId): self
    {
        $this->addFieldToFilter('customer_id', $customerId);
        $this->setOrder('document_id', self::SORT_ORDER_ASC);

        return $this;
    }
}
