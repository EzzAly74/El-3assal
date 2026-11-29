<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Sales\Model\Order;

/**
 * The order states an admin can count towards a tier.
 *
 * STATES, NOT STATUSES. A status is a label a merchant can add, rename and
 * reassign at will; a state is one of the eight Magento itself reasons
 * about. A qualification rule built on statuses would silently change
 * meaning the day somebody renames one, and this rule decides what customers
 * pay.
 */
class OrderStates implements OptionSourceInterface
{
    /**
     * @inheritDoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => Order::STATE_NEW, 'label' => __('New')],
            ['value' => Order::STATE_PENDING_PAYMENT, 'label' => __('Pending Payment')],
            ['value' => Order::STATE_PROCESSING, 'label' => __('Processing')],
            ['value' => Order::STATE_COMPLETE, 'label' => __('Complete')],
            ['value' => Order::STATE_CLOSED, 'label' => __('Closed')],
            ['value' => Order::STATE_CANCELED, 'label' => __('Canceled')],
            ['value' => Order::STATE_HOLDED, 'label' => __('On Hold')],
            ['value' => Order::STATE_PAYMENT_REVIEW, 'label' => __('Payment Review')],
        ];
    }
}
