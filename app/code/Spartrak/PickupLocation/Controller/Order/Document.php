<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Controller\Order;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Psr\Log\LoggerInterface;
use Spartrak\PickupLocation\Model\MethodDocumentResponse;

/**
 * Streams the method document to the customer who owns the order.
 *
 * Every refusal is the same empty 404 — no session, someone else's order, no
 * document — so the endpoint cannot be used to learn which order ids exist.
 * The reason is logged instead.
 */
class Document implements HttpGetActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly CustomerSession $customerSession,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly MethodDocumentResponse $response,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): ResultInterface
    {
        $orderId = (int) $this->request->getParam('order_id');
        $viewerId = (int) $this->customerSession->getCustomerId();

        try {
            if (!$this->customerSession->isLoggedIn()) {
                throw new \RuntimeException('No signed-in customer.');
            }

            $order = $this->orderRepository->get($orderId);
            $ownerId = (int) $order->getCustomerId();

            if ($ownerId === 0 || $ownerId !== $viewerId) {
                throw new \RuntimeException(
                    sprintf('Order belongs to customer %d, requested by %d.', $ownerId, $viewerId)
                );
            }

            return $this->response->create($order);
        } catch (\Exception $e) {
            $this->logger->warning('Spartrak PickupLocation: a method document request was refused.', [
                'order_id' => $orderId,
                'customer_id' => $viewerId,
                'exception' => $e,
            ]);

            return $this->response->notFound();
        }
    }
}
