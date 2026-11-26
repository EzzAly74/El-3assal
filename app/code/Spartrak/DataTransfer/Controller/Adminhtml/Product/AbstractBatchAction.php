<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Controller\Adminhtml\Product;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Spartrak\DataTransfer\Model\Photo\UploadBatch;

/**
 * The import page's background requests: one photo or the sheet in, a
 * preview out, a photo taken back.
 *
 * Security is the backend's own, unchanged: POST only (HttpPostAction), the
 * admin URL secret key and the form key are validated by Magento before
 * execute() runs (BackendValidator), and the ACL resource is the one that
 * grants the Excel import. The batch id is re-checked and scoped to the
 * signed-in admin by UploadBatch. A LocalizedException is a message meant
 * for the admin; anything else is logged in full and answered with a
 * generic message, so no server path or stack trace reaches the browser.
 */
abstract class AbstractBatchAction extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_DataTransfer::product_excel';

    public function __construct(
        Context $context,
        protected readonly UploadBatch $batch,
        private readonly JsonFactory $jsonFactory,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $json = $this->jsonFactory->create();

        try {
            return $json->setData(['ok' => true] + $this->handle((string) $this->getRequest()->getParam('batch')));
        } catch (LocalizedException $e) {
            return $json->setHttpResponseCode(422)->setData(['ok' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->logger->critical('Excel import: a background request failed.', ['exception' => $e]);

            return $json->setHttpResponseCode(500)->setData([
                'ok' => false,
                'error' => (string) __('Something went wrong on the server. Try again; if it keeps happening, the details are in the system log.'),
            ]);
        }
    }

    /**
     * @return array<string, mixed> merged into the JSON answer
     * @throws LocalizedException
     */
    abstract protected function handle(string $batchId): array;
}
