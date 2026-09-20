<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Spartrak\PickupLocation\Setup\DeliveryStatusInstaller;

/**
 * Re-asserts every fulfilment status against every state goods can move in.
 *
 * ===========================================================================
 * THE DEFECT THIS CLOSES
 * ===========================================================================
 * On a freshly placed order the admin's status dropdown offered `Pending` and
 * `Awaiting approval` and nothing else — no Packed, no Out for delivery, no
 * Ready for collection, no Delivered. It read as though the fulfilment
 * vocabulary belonged to one payment method; what it actually tracked was the
 * order's STATE.
 *
 * Magento builds that dropdown from `getStateStatuses($order->getState())`, and
 * these statuses were assigned to `processing` and `complete` only. An order
 * paid on collection is neither: it sits in state `new` from the moment it is
 * placed until somebody invoices it, which on this store happens when the money
 * arrives — after the parcel has been packed, carried and handed over. So the
 * whole journey of a cash order happened in a state where none of the stations
 * could be set, and
 * Magento\Sales\Controller\Adminhtml\Order\AddComment discards a posted status
 * that is not assigned to the current state WITHOUT raising anything. No
 * dropdown entry, no error, no way through.
 *
 * Model\DeliveryStatus::FULFILMENT_STATES now lists all four states goods can
 * be moving in, with the reasoning; this patch writes that list to the
 * database for installations where the earlier, narrower one already ran.
 *
 * ===========================================================================
 * WHY A THIRD PATCH
 * ===========================================================================
 * `AddDeliveryStatuses` and `ReassignDeliveryStatusStates` are both recorded in
 * `patch_list` and neither runs again. Widening the list in code alone would
 * therefore fix new installations and leave every existing one exactly as it
 * is — which is the environment the bug was found on.
 *
 * ===========================================================================
 * IT ONLY ADDS
 * ===========================================================================
 * `Status::assignState()` writes through `insertOnDuplicate`, so re-asserting a
 * pair that already exists is a no-op, and nothing is UNassigned — a merchant
 * who has assigned one of these statuses to a further state of their own keeps
 * it, because removing an assignment could take a status out from under an
 * order currently carrying it.
 *
 * `false` for isDefault throughout, as ever: see Model\DeliveryStatus for why
 * none of these may become a state's default status, and
 * Plugin\Sales\KeepFulfilmentStage for what stops Magento's own state handler
 * wiping one.
 */
class WidenDeliveryStatusStates implements DataPatchInterface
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
        return [
            // Every status has to exist before its states can be re-asserted,
            // the branch station included.
            AddDeliveryStatuses::class,
            AddReadyForPickupStatus::class,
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
        $this->moduleDataSetup->startSetup();

        // No argument: every status this module owns, which is the point —
        // the list being widened is the one they all now share.
        $this->installer->install();

        $this->moduleDataSetup->endSetup();

        return $this;
    }
}
