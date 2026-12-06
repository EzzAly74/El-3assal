<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Observer;

use Magento\Catalog\Model\Product;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Spartrak\B2bPricing\Model\Price\Projector;

/**
 * Storefront product and collection loads: the shopper's own prices, under
 * the session's customer group. What is written, and why `price` becomes the
 * business price, is Model\Price\Projector's note.
 *
 * Frontend only (etc/frontend/events.xml): a projected product saved from the
 * admin, an import or a REST write would write the shopper's price into the
 * catalogue.
 */
class ProjectB2bPrices implements ObserverInterface
{
    public function __construct(
        private readonly CustomerSession $customerSession,
        private readonly Projector $projector
    ) {
    }

    public function execute(Observer $observer): void
    {
        $this->projector->projectAll(
            $this->products($observer),
            (int) $this->customerSession->getCustomerGroupId()
        );
    }

    /**
     * The event carries either one product or a whole collection.
     *
     * @return iterable<mixed>
     */
    private function products(Observer $observer): iterable
    {
        $event = $observer->getEvent();

        $product = $event->getData('product');
        if ($product instanceof Product) {
            return [$product];
        }

        $collection = $event->getData('collection');
        if ($collection !== null && is_iterable($collection)) {
            return $collection;
        }

        return [];
    }
}
