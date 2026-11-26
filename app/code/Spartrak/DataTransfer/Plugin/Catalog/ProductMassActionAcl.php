<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Plugin\Catalog;

use Magento\Catalog\Ui\Component\Product\MassAction;
use Magento\Framework\AuthorizationInterface;
use Spartrak\DataTransfer\Controller\Adminhtml\Product\MassExport;

/**
 * Core's product-grid mass actions filter themselves by ACL, by action type,
 * and treat a type they do not know as allowed. This teaches it ours, so the
 * "Export to Excel" action is not shown to a role that would be refused.
 */
class ProductMassActionAcl
{
    public const ACTION_TYPE = 'spartrak_excel_export';

    public function __construct(
        private readonly AuthorizationInterface $authorization
    ) {
    }

    /**
     * @param MassAction $subject
     * @param bool $result
     * @param string $actionType
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterIsActionAllowed(MassAction $subject, bool $result, $actionType): bool
    {
        if ($actionType !== self::ACTION_TYPE) {
            return $result;
        }

        return $result && $this->authorization->isAllowed(MassExport::ADMIN_RESOURCE);
    }
}
