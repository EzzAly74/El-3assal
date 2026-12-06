<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\ResourceModel\ApplicationField;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Spartrak\B2b\Model\ApplicationField as ApplicationFieldModel;
use Spartrak\B2b\Model\ResourceModel\ApplicationField as ApplicationFieldResource;

class Collection extends AbstractCollection
{
    /** @var string */
    protected $_idFieldName = 'code';

    protected function _construct(): void
    {
        $this->_init(ApplicationFieldModel::class, ApplicationFieldResource::class);
    }
}
