<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Controller\Adminhtml\MethodDocument;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;
use Spartrak\PickupLocation\Model\MethodDocument;

/**
 * Attach, replace or remove the document on an order's delivery / pickup method.
 *
 * POST only, behind the backend form key (a Backend Action that does not opt
 * out of CSRF validation) and its own ACL resource. The work itself is
 * Model\MethodDocument's; this class only translates the request.
 */
class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_PickupLocation::method_document';

    private const FILE_FIELD = 'method_document';

    public function __construct(
        Context $context,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly MethodDocument $methodDocument,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $orderId = (int) $this->getRequest()->getParam('order_id');
        $redirect = $this->resultRedirectFactory->create();

        if ($orderId === 0) {
            $this->messageManager->addErrorMessage(__('We could not tell which order that was for.'));

            return $redirect->setPath('sales/order/index');
        }

        $redirect->setPath('sales/order/view', ['order_id' => $orderId]);

        try {
            $order = $this->orderRepository->get($orderId);

            if (!$order instanceof Order) {
                throw new LocalizedException(__('We could not tell which order that was for.'));
            }

            if ($this->getRequest()->getParam('remove')) {
                $this->methodDocument->remove($order);
                $this->messageManager->addSuccessMessage(__('The delivery document was removed.'));

                return $redirect;
            }

            $file = $this->getRequest()->getFiles(self::FILE_FIELD);

            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                throw new LocalizedException(__('Please choose an image to attach.'));
            }

            $this->methodDocument->attach($order, $file);
            $this->messageManager->addSuccessMessage(
                __('The delivery document was saved. The customer can now see it on their order page.')
            );
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Exception $e) {
            $this->logger->critical($e);
            $this->messageManager->addErrorMessage(__('We could not save the delivery document.'));
        }

        return $redirect;
    }
}
