<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Controller\Adminhtml\Excel;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Spartrak\DataTransfer\Model\ExportFile;
use Spartrak\DataTransfer\Model\Product\Exporter;

/**
 * Excel Export > Products: EVERY product, as the product sheet — the
 * default-scope sheet, or one store view's own values (e.g. the Arabic
 * names). The same sheet the product grid's "Export to Excel" writes; this
 * path simply does not need a grid selection. Synchronous: no queue, no cron.
 */
class Products extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_DataTransfer::product_excel';

    public function __construct(
        Context $context,
        private readonly CollectionFactory $collectionFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly Exporter $exporter,
        private readonly ExportFile $exportFile,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface|ResponseInterface
    {
        try {
            $storeId = (int) $this->getRequest()->getParam('store_id', 0);
            $storeId = $storeId > 0 ? (int) $this->storeManager->getStore($storeId)->getId() : null;
            $ids = $this->collectionFactory->create()->getAllIds();

            if ($ids === []) {
                throw new LocalizedException(__('There are no products to export.'));
            }

            return $this->exportFile->download($this->exporter->export($ids, $storeId));
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->logger->critical('Spartrak DataTransfer: product Excel export failed.', ['exception' => $e]);
            $this->messageManager->addErrorMessage(__('The Excel export could not be created.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
