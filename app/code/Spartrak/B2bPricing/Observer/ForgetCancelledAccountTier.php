<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Observer;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Spartrak\B2bPricing\Model\ResourceModel\TierAssignment;

/**
 * A cancelled business account leaves its tier.
 *
 * Spartrak_B2b's Cancellation has already moved the customer to the retail
 * group on its own save, so there is no group to sync here — only the
 * membership row, which would otherwise put the customer straight back into
 * the old tier (and the admin's "who is in this tier?" grid) if they ever
 * applied again. A manual pin goes too: it was a decision about a business
 * account that no longer exists.
 */
class ForgetCancelledAccountTier implements ObserverInterface
{
    public function __construct(
        private readonly TierAssignment $assignments
    ) {
    }

    public function execute(Observer $observer): void
    {
        $customer = $observer->getEvent()->getData('customer');

        if ($customer instanceof CustomerInterface && $customer->getId() !== null) {
            $this->assignments->unassign([(int) $customer->getId()]);
        }
    }
}
