<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Observer;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;
use Spartrak\Rfq\Model\RequestRepository;
use Spartrak\Rfq\Model\Status;

/**
 * spartrak_b2b_account_cancel_before: a business account that is being
 * cancelled can no longer accept, decline or negotiate, so its open requests
 * become `cancelled`. Accepted and declined ones stay as they are (history).
 * The customer never sees the status (RequestRepository hides it); the admin
 * grid does.
 *
 * A failure is logged and does not stop the cancellation the customer asked
 * for: the requests would be unreachable anyway, as Access refuses every
 * quotation page to a non-business account.
 */
class CancelOpenRequests implements ObserverInterface
{
    public function __construct(
        private readonly RequestRepository $repository,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(Observer $observer): void
    {
        $customer = $observer->getEvent()->getData('customer');

        if (!$customer instanceof CustomerInterface || !$customer->getId()) {
            return;
        }

        foreach ($this->repository->openForCustomer((int) $customer->getId()) as $request) {
            try {
                $request->setData('status', Status::CANCELLED);
                $this->repository->save($request);
            } catch (\Exception $e) {
                $this->logger->error(
                    'Spartrak_Rfq: request ' . $request->getIncrementId() . ' was not cancelled',
                    ['exception' => $e]
                );
            }
        }
    }
}
