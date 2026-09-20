<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Spartrak\PickupLocation\Model\DeliveryStatus;
use Spartrak\PickupLocation\Setup\DeliveryStatusInstaller;

/**
 * Adds `جاهز للاستلام من الفرع` as a real order status.
 *
 * ===========================================================================
 * THE DEFECT THIS CLOSES
 * ===========================================================================
 * The storefront already showed that sentence: the tracking rail renames its
 * third station per fulfilment channel, so a branch shopper read
 * `جاهز للاستلام من الفرع` where a courier shopper read
 * `شحنتك في الطريق اليك`. Underneath, both were the one status
 * `spartrak_out_for_delivery`.
 *
 * So the wording existed only on the customer's screen. The admin's status
 * dropdown, the order grid, the status filter, the order emails and every
 * report said "Out for delivery" about a parcel sitting on a shelf in a shop —
 * and there was no way for the branch to record what had actually happened,
 * because the thing that happened had no name in the system.
 *
 * ===========================================================================
 * A SEPARATE PATCH, NOT AN EDIT TO AddDeliveryStatuses
 * ===========================================================================
 * That patch has already run on every existing environment and a data patch is
 * never re-applied, so adding a fifth code to its list would create the status
 * on fresh installs only. Every install needs it; a new patch is the only thing
 * that reaches them all.
 *
 * It declares the original patch as a dependency so the ordering is stated
 * rather than left to whichever class the patch collector happened to reach
 * first — the two touch the same table and the same status vocabulary.
 *
 * The create/assign rules are Setup\DeliveryStatusInstaller's, shared with that
 * patch: a status is created only when absent, an existing label is never
 * overwritten, and every state it may stand in is re-asserted.
 */
class AddReadyForPickupStatus implements DataPatchInterface
{
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly DeliveryStatusInstaller $installer
    ) {
    }

    /**
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [AddDeliveryStatuses::class];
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
        $this->moduleDataSetup->startSetup();

        $this->installer->install([DeliveryStatus::READY_FOR_PICKUP]);

        $this->moduleDataSetup->endSetup();

        return $this;
    }
}
