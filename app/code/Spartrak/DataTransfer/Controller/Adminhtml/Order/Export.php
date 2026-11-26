<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Controller\Adminhtml\Order;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Ui\Component\MassAction\Filter;
use Spartrak\DataTransfer\Model\ExportFile;
use Psr\Log\LoggerInterface;
use Spartrak\DataTransfer\Model\Order\Exporter;

/**
 * Sales > Orders > Export > "Excel (order details)".
 *
 * Reached from the order grid's own Export button (see
 * view/adminhtml/ui_component/sales_order_grid.xml). In 2.4.8 that button
 * sends the grid's namespace, filters, search and selection as an AJAX POST
 * and downloads the response as a blob (Magento_Ui/js/grid/export.js
 * postRequest()) — the same request core's CSV export receives. POST is
 * therefore the real entry point; GET is kept for a direct link.
 *
 * A FAILURE IS AN HTTP ERROR, NEVER A REDIRECT. The caller is an XHR expecting
 * a file: a redirect would be followed silently and the grid page's HTML
 * offered as the download. A 4xx/5xx makes the grid show its error alert, and
 * the message itself is queued so it appears on the next page load. The orders are resolved the way core resolves them
 * (Ui\Model\Export\ConvertToCsv): prepare the listing, apply the selection,
 * page through the data provider. Only the ids are taken from the grid; the
 * sheet itself is built from the orders (Model\Order\Exporter).
 */
class Export extends Action implements HttpGetActionInterface, HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_DataTransfer::order_excel';

    private const PAGE_SIZE = 500;

    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly Exporter $exporter,
        private readonly ExportFile $exportFile,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface|ResponseInterface
    {
        try {
            $ids = $this->orderIds();

            if ($ids === []) {
                return $this->failure(400, (string) __('There are no orders to export.'));
            }

            return $this->exportFile->download($this->exporter->export($ids));
        } catch (\Magento\Framework\Exception\LocalizedException $e) {
            return $this->failure(400, $e->getMessage());
        } catch (\Throwable $e) {
            $this->logger->critical('Spartrak DataTransfer: order Excel export failed.', ['exception' => $e]);

            return $this->failure(500, (string) __('The Excel export could not be created.'));
        }
    }

    private function failure(int $status, string $message): Raw
    {
        $this->messageManager->addErrorMessage($message);

        /** @var Raw $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_RAW);
        $result->setHttpResponseCode($status);
        $result->setHeader('Content-Type', 'text/plain; charset=UTF-8', true);
        $result->setContents($message);

        return $result;
    }

    /**
     * @return int[]
     */
    private function orderIds(): array
    {
        $component = $this->filter->getComponent();
        $this->filter->prepareComponent($component);
        $this->filter->applySelectionOnTargetProvider();

        $dataProvider = $component->getContext()->getDataProvider();
        $criteria = $dataProvider->getSearchCriteria()->setPageSize(self::PAGE_SIZE);
        $ids = [];
        $page = 1;
        $pages = null;
        $total = 0;

        do {
            $criteria->setCurrentPage($page);
            $result = $dataProvider->getSearchResult();

            if ($pages === null) {
                $total = (int) $result->getTotalCount();
                $pages = (int) ceil($total / self::PAGE_SIZE);
            }

            $result->setTotalCount($total);

            foreach ($result->getItems() as $item) {
                $ids[] = (int) $item->getId();
            }

            $page++;
        } while ($page <= $pages);

        return $ids;
    }
}
