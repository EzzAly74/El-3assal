<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Observer;

use Magento\Customer\Model\Customer;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Spartrak\B2b\Model\Document\Storage;

/**
 * A deleted customer's application documents leave the disk with them.
 *
 * The rows already went by ON DELETE CASCADE; a database cannot delete files.
 * Leaving them would keep a business's commercial register and tax card on
 * the server with nothing left that points at them — no reason to hold them,
 * and no way to find them on a data-deletion request.
 */
class DeleteCustomerDocuments implements ObserverInterface
{
    public function __construct(
        private readonly Storage $storage
    ) {
    }

    public function execute(Observer $observer): void
    {
        $customer = $observer->getEvent()->getData('customer');

        if (!$customer instanceof Customer || !$customer->getId()) {
            return;
        }

        $this->storage->removeCustomerDirectory((int) $customer->getId());
    }
}
