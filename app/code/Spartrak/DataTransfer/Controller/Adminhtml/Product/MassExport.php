<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Controller\Adminhtml\Product;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Ui\Component\MassAction\Filter;
use Spartrak\DataTransfer\Model\ExportFile;
use Spartrak\DataTransfer\Model\Product\Exporter;

/**
 * Catalog > Products > Actions > "Export to Excel".
 *
 * The selection is the grid's own — core's MassAction\Filter resolves the
 * ticked rows, or "select all" against the grid's current filters and search,
 * exactly as the grid's other mass actions do.
 *
 * The grid's store-view switcher decides the sheet's shape: All Store Views
 * gives the default-scope sheet; one store view (the Arabic one, say) gives
 * that store's own values with store_view_code filled in.
 *
 * Synchronous on purpose: the file downloads straight away, with no message
 * queue or cron in between (unlike System > Data Transfer > Export).
 */
class MassExport extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_DataTransfer::product_excel';

    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly CollectionFactory $collectionFactory,
        private readonly Exporter $exporter,
        private readonly ExportFile $exportFile
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface|ResponseInterface
    {
        try {
            $ids = $this->filter->getCollection($this->collectionFactory->create())->getAllIds();

            if ($ids === []) {
                $this->messageManager->addErrorMessage(__('Select at least one product to export.'));

                return $this->resultRedirectFactory->create()->setPath('catalog/product/');
            }

            return $this->exportFile->download($this->exporter->export($ids, $this->storeFilter()));
        } catch (\Magento\Framework\Exception\LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Exception $e) {
            $this->messageManager->addExceptionMessage($e, __('The Excel export could not be created.'));
        }

        return $this->resultRedirectFactory->create()->setPath('catalog/product/');
    }

    /**
     * The grid's store-view filter, or null for All Store Views.
     */
    private function storeFilter(): ?int
    {
        $filters = $this->getRequest()->getParam('filters');
        $storeId = is_array($filters) && isset($filters['store_id']) ? (int) $filters['store_id'] : 0;

        return $storeId > 0 ? $storeId : null;
    }
}
