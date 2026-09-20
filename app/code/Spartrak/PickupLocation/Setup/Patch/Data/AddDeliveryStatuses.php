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
 * Creates the four fulfilment statuses the tracking stepper launched with and
 * assigns each to its states.
 *
 * Stores > Order Status shows only Magento's own thirteen on a fresh install
 * (verified on this project's admin), so all four are new rows.
 *
 * ===========================================================================
 * WHY A DATA PATCH AND NOT A MANUAL ADMIN STEP
 * ===========================================================================
 * The gate in Observer\RequireConsignmentBeforeDispatch matches on
 * DeliveryStatus::OUT_FOR_DELIVERY. If that status only exists because someone
 * typed it into the admin on one environment, then on every other environment
 * the gate matches nothing, the status is simply absent from the dropdown, and
 * the whole feature silently does not exist. A status the code depends on is
 * schema, not configuration.
 *
 * ===========================================================================
 * IT NAMES ITS FOUR RATHER THAN INSTALLING "ALL OF THEM"
 * ===========================================================================
 * It used to iterate DeliveryStatus::all(), which reads well until a fifth
 * status is added to that table: this patch has already run on every existing
 * install and will never run again, so the new one would exist on fresh
 * installs and be missing everywhere else — the worst of both, and invisible
 * until a merchant went looking for it in the dropdown.
 *
 * A patch is a record of one migration, so it states exactly which statuses IT
 * introduced. Anything added later brings its own patch;
 * AddReadyForPickupStatus is the first.
 *
 * The create/assign rules themselves are in Setup\DeliveryStatusInstaller, so
 * the two patches cannot apply them differently.
 */
class AddDeliveryStatuses implements DataPatchInterface
{
    /**
     * The statuses this migration introduced. Written out rather than derived,
     * for the reason in the class header.
     */
    private const CODES = [
        DeliveryStatus::AWAITING_APPROVAL,
        DeliveryStatus::PACKED,
        DeliveryStatus::OUT_FOR_DELIVERY,
        DeliveryStatus::DELIVERED,
    ];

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
        return [];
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

        $this->installer->install(self::CODES);

        $this->moduleDataSetup->endSetup();

        return $this;
    }
}
