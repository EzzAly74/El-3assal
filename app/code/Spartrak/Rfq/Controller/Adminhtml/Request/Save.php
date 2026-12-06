<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Controller\Adminhtml\Request;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;
use Spartrak\Rfq\Model\Admin\Pricing;
use Spartrak\Rfq\Model\RequestRepository;

/**
 * Saves the priced lines, the sales note, free shipping and the quotation
 * PDF; with `send`, also makes the quotation ready and emails the customer.
 */
class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_Rfq::price';

    private const PDF_FIELD = 'quotation_pdf';

    public function __construct(
        Context $context,
        private readonly RequestRepository $repository,
        private readonly Pricing $pricing,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $requestId = (int) $this->getRequest()->getParam('id');
        $send = (bool) $this->getRequest()->getParam('send');

        try {
            $request = $this->repository->get($requestId);
            $lines = $this->getRequest()->getParam('lines', []);

            $this->pricing->save(
                $request,
                is_array($lines) ? $lines : [],
                (string) $this->getRequest()->getParam('sales_note', ''),
                (bool) $this->getRequest()->getParam('free_shipping'),
                $this->hasUpload() ? self::PDF_FIELD : null,
                $send
            );

            $this->messageManager->addSuccessMessage(
                $send ? __('The quotation is sent to the customer.') : __('The quotation is saved.')
            );
        } catch (NoSuchEntityException) {
            $this->messageManager->addErrorMessage(__('This quotation no longer exists.'));

            return $this->resultRedirectFactory->create()->setPath('spartrak_rfq/request/index');
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->logger->critical($e);
            $this->messageManager->addErrorMessage(__('Something went wrong while saving the quotation. Check the error log.'));
        }

        return $this->resultRedirectFactory->create()->setPath('spartrak_rfq/request/edit', ['id' => $requestId]);
    }

    private function hasUpload(): bool
    {
        $file = $this->getRequest()->getFiles(self::PDF_FIELD);

        return is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    }
}
