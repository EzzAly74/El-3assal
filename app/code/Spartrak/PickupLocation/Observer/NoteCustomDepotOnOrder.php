<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use Spartrak\PickupLocation\Model\CustomDepot;

/**
 * Puts a depot the shopper added themselves on the order as a note the admin
 * reads (the business rule for "اضف موقف": the depot is not saved to the
 * depot list, it appears on the order for the admin).
 *
 * At `sales_model_service_quote_submit_before`: the order has its converted
 * addresses (the fieldset has already copied `spartrak_pickup_custom` across)
 * and has not been saved, so the note is written in the same save as the
 * order — never an order without it, never a second write.
 *
 * Not visible on the storefront and not e-mailed: it is the admin's working
 * note. The shopper sees their depot on their own order page through the
 * address snapshot, as for any other depot.
 */
class NoteCustomDepotOnOrder implements ObserverInterface
{
    public function __construct(
        private readonly CustomDepot $customDepot
    ) {
    }

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getData('order');

        if (!$order instanceof Order || $order->getIsVirtual()) {
            return;
        }

        $address = $order->getShippingAddress();

        if (!$this->customDepot->isCustom($address)) {
            return;
        }

        $order->addCommentToStatusHistory(
            (string) __(
                'Customer-added depot (not in the depot list). Name: %1 | Governorate: %2 | Details: %3',
                (string) $address->getData('spartrak_pickup_name'),
                (string) $address->getRegion(),
                (string) $address->getData('spartrak_pickup_address')
            ),
            false,
            false
        );
    }
}
