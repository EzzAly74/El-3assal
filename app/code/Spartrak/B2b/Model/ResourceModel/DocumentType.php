<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class DocumentType extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('spartrak_b2b_document_type', 'type_id');
    }
}
