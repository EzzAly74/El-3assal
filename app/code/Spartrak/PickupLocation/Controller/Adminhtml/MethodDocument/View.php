<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Controller\Adminhtml\MethodDocument;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Psr\Log\LoggerInterface;
use Spartrak\PickupLocation\Model\MethodDocumentResponse;

/**
 * Shows the method document to an admin. The file is under var/ (see
 * Model\MethodDocumentStorage), so this is the only way the admin sees it.
 *
 * Gated on order VIEW, not on the attach resource: anyone allowed to open the
 * order may see what the customer sees on it.
 */
class View extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Sales::actions_view';

    public function __construct(
        Context $context,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly MethodDocumentResponse $response,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $orderId = (int) $this->getRequest()->getParam('order_id');

        try {
            return $this->response->create($this->orderRepository->get($orderId));
        } catch (\Exception $e) {
            $this->logger->warning('Spartrak PickupLocation: a method document could not be served.', [
                'order_id' => $orderId,
                'exception' => $e,
            ]);

            return $this->response->notFound();
        }
    }
}
