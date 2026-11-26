<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Controller\Adminhtml\Excel;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory;
use Psr\Log\LoggerInterface;
use Spartrak\DataTransfer\Model\ExportFile;
use Spartrak\DataTransfer\Model\Order\Exporter;

/**
 * Excel Export > Orders: the detailed order sheet (one row per item) for an
 * optional date range, status and store view. Dates are the admin's own
 * calendar days, converted to UTC for the query — "1 October" means the
 * store's 1 October, not Greenwich's.
 */
class Orders extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_DataTransfer::order_excel';

    public function __construct(
        Context $context,
        private readonly CollectionFactory $collectionFactory,
        private readonly TimezoneInterface $timezone,
        private readonly Exporter $exporter,
        private readonly ExportFile $exportFile,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface|ResponseInterface
    {
        try {
            $collection = $this->collectionFactory->create();
            $from = $this->date('date_from');
            $to = $this->date('date_to');

            if ($from !== null) {
                $collection->addFieldToFilter('created_at', ['gteq' => $this->utc($from . ' 00:00:00')]);
            }

            if ($to !== null) {
                $collection->addFieldToFilter('created_at', ['lteq' => $this->utc($to . ' 23:59:59')]);
            }

            $statuses = array_filter(array_map('strval', (array) $this->getRequest()->getParam('status', [])));

            if ($statuses !== []) {
                $collection->addFieldToFilter('status', ['in' => $statuses]);
            }

            $storeId = (int) $this->getRequest()->getParam('store_id', 0);

            if ($storeId > 0) {
                $collection->addFieldToFilter('store_id', ['eq' => $storeId]);
            }

            $ids = array_map('intval', $collection->getAllIds());

            if ($ids === []) {
                throw new LocalizedException(__('No orders match these filters.'));
            }

            return $this->exportFile->download($this->exporter->export($ids));
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->logger->critical('Spartrak DataTransfer: order Excel export failed.', ['exception' => $e]);
            $this->messageManager->addErrorMessage(__('The Excel export could not be created.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }

    /**
     * A Y-m-d from the native date input, or null when empty.
     *
     * @throws LocalizedException
     */
    private function date(string $param): ?string
    {
        $value = trim((string) $this->getRequest()->getParam($param, ''));

        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw new LocalizedException(__('Please enter the dates as YYYY-MM-DD.'));
        }

        return $value;
    }

    private function utc(string $local): string
    {
        return $this->timezone->convertConfigTimeToUtc($local);
    }
}
