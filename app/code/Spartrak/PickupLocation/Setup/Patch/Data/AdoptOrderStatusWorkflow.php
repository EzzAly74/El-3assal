<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\Status as StatusResource;
use Spartrak\PickupLocation\Model\DeliveryStatus;

/**
 * Puts the business's order workflow (2026-10-19) into the database:
 *
 *   Pending Approval -> Processing -> Ready for Shipment -> Shipped -> Delivered
 *
 * See Model\DeliveryStatus for the mapping onto status codes. Four things:
 *
 * 1. RELABEL. `Awaiting approval`, `Packed` and `Out for delivery` become
 *    `Pending Approval`, `Ready for Shipment` and `Shipped` — but only where the
 *    row still carries the label this module shipped. A merchant who renamed a
 *    status in Stores > Order Status keeps their name; that is the same rule
 *    Setup\DeliveryStatusInstaller applies on create.
 *
 * 2. PENDING APPROVAL IS THE DEFAULT OF STATE `new`. ResourceModel assignState()
 *    clears the previous default for the state in the same call, so core
 *    `pending` stays assigned (orders already carrying it are untouched) but is
 *    no longer what a new order is stamped with.
 *
 * 3. CORE `processing` IS ALSO ASSIGNED TO `new`. A cash order is approved and
 *    prepared long before it is invoiced, and Magento's AddComment controller
 *    silently drops a posted status that is not assigned to the current state
 *    — so without this, Processing could not be selected on exactly the orders
 *    that need it.
 *
 * 4. THE OFFLINE METHODS' "NEW ORDER STATUS". Order\Payment::place() stamps the
 *    method's configured `order_status`, not the state default, and core ships
 *    `pending` for every offline method. etc/config.xml changes that default;
 *    this rewrites stored values that are still `pending`, i.e. still core's
 *    default saved by somebody pressing Save on the payment page. Any other
 *    stored choice is the merchant's and is left alone.
 */
class AdoptOrderStatusWorkflow implements DataPatchInterface
{
    /**
     * status => [label this module shipped, label the workflow names]
     */
    private const RELABEL = [
        DeliveryStatus::AWAITING_APPROVAL => ['Awaiting approval', 'Pending Approval'],
        DeliveryStatus::PACKED => ['Packed', 'Ready for Shipment'],
        DeliveryStatus::OUT_FOR_DELIVERY => ['Out for delivery', 'Shipped'],
    ];

    /**
     * Must match the methods etc/config.xml sets.
     */
    private const NEW_ORDER_STATUS_PATHS = [
        'payment/cashondelivery/order_status',
        'payment/checkmo/order_status',
        'payment/banktransfer/order_status',
        'payment/purchaseorder/order_status',
        'payment/free/order_status',
    ];

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly StatusResource $statusResource
    ) {
    }

    /**
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [
            AddDeliveryStatuses::class,
            WidenDeliveryStatusStates::class,
            AddReadyAtStationStatus::class,
        ];
    }

    /**
     * @return string[]
     */
    public function getAliases(): array
    {
        return [];
    }

    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $connection->startSetup();

        $statusTable = $this->moduleDataSetup->getTable('sales_order_status');

        foreach (self::RELABEL as $code => [$shipped, $workflow]) {
            $connection->update(
                $statusTable,
                ['label' => $workflow],
                ['status = ?' => $code, 'label = ?' => $shipped]
            );
        }

        $this->statusResource->assignState(DeliveryStatus::AWAITING_APPROVAL, Order::STATE_NEW, true, true);

        foreach (DeliveryStatus::PROCESSING_STATES as $state) {
            // Core already assigns it to `processing`, as that state's default.
            // Re-asserting it there would reset a default the merchant chose.
            if ($state === Order::STATE_PROCESSING) {
                continue;
            }

            $this->statusResource->assignState(DeliveryStatus::PROCESSING, $state, false, true);
        }

        $connection->update(
            $this->moduleDataSetup->getTable('core_config_data'),
            ['value' => DeliveryStatus::AWAITING_APPROVAL],
            ['path IN (?)' => self::NEW_ORDER_STATUS_PATHS, 'value = ?' => 'pending']
        );

        $connection->endSetup();

        return $this;
    }
}
