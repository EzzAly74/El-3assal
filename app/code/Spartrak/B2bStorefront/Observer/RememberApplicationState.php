<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Observer;

use Magento\Customer\Model\Customer;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Spartrak\B2bStorefront\Model\ApplicationState;

/**
 * On sign-in, cache the application state from the customer the event
 * already carries — the first request after login then needs no lookup.
 */
class RememberApplicationState implements ObserverInterface
{
    public function __construct(
        private readonly ApplicationState $applicationState
    ) {
    }

    public function execute(Observer $observer): void
    {
        $customer = $observer->getEvent()->getData('customer');

        if ($customer instanceof Customer) {
            $this->applicationState->remember($customer->getDataModel());
        }
    }
}
