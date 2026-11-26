<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\OrderNotification\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Psr\Log\LoggerInterface;
use Spartrak\OrderNotification\Model\Config;
use Spartrak\OrderNotification\Model\ResourceModel\AlertQueue;

/**
 * Queues the staff alert for a freshly placed order.
 *
 * ===========================================================================
 * WHY A QUEUE AND NOT A SEND
 * ===========================================================================
 * Sending here would put an SMTP round trip — hundreds of milliseconds, or a
 * timeout when the mail server is slow — inside the shopper's "Place order"
 * click. This costs one indexed INSERT (a config read that is already cached
 * decides whether even that happens); Cron\SendOrderAlerts sends within a
 * minute.
 *
 * A failure here is logged and swallowed ON PURPOSE: the order is already
 * placed and paid for, and a staff email must never turn a successful order
 * into an error page for the customer.
 */
class QueueOrderAlert implements ObserverInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly AlertQueue $queue,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getData('order');

        if (!$order instanceof OrderInterface || !$order->getEntityId()) {
            return;
        }

        if (!$this->config->isEnabled((int) $order->getStoreId())) {
            return;
        }

        try {
            $this->queue->enqueue((int) $order->getEntityId());
        } catch (\Exception $exception) {
            $this->logger->error(
                'Spartrak_OrderNotification: could not queue the new order alert for order '
                . $order->getIncrementId() . ': ' . $exception->getMessage(),
                ['exception' => $exception]
            );
        }
    }
}
