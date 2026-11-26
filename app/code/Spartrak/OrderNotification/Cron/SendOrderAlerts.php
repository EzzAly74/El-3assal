<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\OrderNotification\Cron;

use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;
use Spartrak\OrderNotification\Model\AlertSender;
use Spartrak\OrderNotification\Model\ResourceModel\AlertQueue;

/**
 * Sends the queued new-order alerts, oldest first.
 *
 * - One run at a time (a lock on top of cron's own), so an order is never
 *   picked up by two overlapping runs.
 * - At most BATCH emails per run, so a backlog after a mail outage drains over
 *   a few minutes instead of one run that outlives its schedule.
 * - Each order gets MAX_ATTEMPTS tries, one per run. The attempt is counted
 *   before the send, and the last error is stored on the row; after the last
 *   try the row is marked failed and logged, never retried for ever.
 */
class SendOrderAlerts
{
    private const LOCK = 'spartrak_order_alert_send';

    private const BATCH = 50;

    public const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly AlertQueue $queue,
        private readonly AlertSender $sender,
        private readonly LockManagerInterface $lockManager,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        if (!$this->lockManager->lock(self::LOCK, 0)) {
            return;
        }

        try {
            foreach ($this->queue->pending(self::BATCH, self::MAX_ATTEMPTS) as $orderId) {
                $this->sendOne($orderId);
            }
        } finally {
            $this->lockManager->unlock(self::LOCK);
        }
    }

    private function sendOne(int $orderId): void
    {
        $attempt = $this->queue->startAttempt($orderId);

        try {
            if ($this->sender->send($orderId)) {
                $this->queue->markSent($orderId);

                return;
            }

            // Switched off since the order was queued: nothing was sent and
            // nothing should be retried, and the row says so.
            $this->queue->markError($orderId, 'The new order alert was disabled for this store before it was sent.', true);
        } catch (\Exception $exception) {
            $final = $attempt >= self::MAX_ATTEMPTS;
            $this->queue->markError($orderId, $exception->getMessage(), $final);

            $this->logger->error(
                sprintf(
                    'Spartrak_OrderNotification: new order alert for order id %d failed (attempt %d of %d%s): %s',
                    $orderId,
                    $attempt,
                    self::MAX_ATTEMPTS,
                    $final ? ', giving up' : '',
                    $exception->getMessage()
                ),
                ['exception' => $exception]
            );
        }
    }
}
