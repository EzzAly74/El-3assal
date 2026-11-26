<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Controller\Adminhtml\BrandModel;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\ResultInterface;
use Spartrak\Catalog\Model\BrandModel\SheetExporter;
use Spartrak\DataTransfer\Model\ExportFile;

/**
 * Downloads every brand -> model link as an .xlsx. Read-only, so GET; the
 * admin URL's secret key and the ACL still apply.
 */
class Export extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_Catalog::brand_models';

    public function __construct(
        Context $context,
        private readonly SheetExporter $exporter,
        private readonly ExportFile $exportFile
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface|ResponseInterface
    {
        try {
            return $this->exportFile->download($this->exporter->export());
        } catch (\Magento\Framework\Exception\LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Exception $exception) {
            $this->messageManager->addExceptionMessage($exception, __('The Excel export could not be created.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/');
    }
}
