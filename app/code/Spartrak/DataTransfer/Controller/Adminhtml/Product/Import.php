<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Controller\Adminhtml\Product;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\View\Result\Page;

/**
 * Catalog > Inventory > Excel Product Import — the upload form.
 */
class Import extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_DataTransfer::product_excel';

    public function execute(): Page
    {
        /** @var Page $page */
        $page = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $page->setActiveMenu('Spartrak_DataTransfer::product_excel_import');
        $page->getConfig()->getTitle()->prepend(__('Excel Product Import'));

        return $page;
    }
}
