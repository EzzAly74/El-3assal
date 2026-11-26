<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Controller\Adminhtml\Excel;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\View\Result\Page;

/**
 * System > Data Transfer > Excel Export — the page.
 *
 * Open to a role holding EITHER Excel privilege; the page then shows only the
 * section(s) that role may use (ViewModel\ExcelExport).
 */
class Index extends Action implements HttpGetActionInterface
{
    public function execute(): Page
    {
        /** @var Page $page */
        $page = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $page->setActiveMenu('Spartrak_DataTransfer::excel_export');
        $page->getConfig()->getTitle()->prepend(__('Excel Export'));

        return $page;
    }

    protected function _isAllowed(): bool
    {
        return $this->_authorization->isAllowed('Spartrak_DataTransfer::product_excel')
            || $this->_authorization->isAllowed('Spartrak_DataTransfer::order_excel');
    }
}
