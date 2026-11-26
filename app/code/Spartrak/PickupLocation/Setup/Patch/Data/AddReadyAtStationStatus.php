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
 * Adds `جاهز للاستلام من الموقف` as a real order status — station 2 for a
 * `موقف` order without a driver. See Model\DeliveryStatus::READY_AT_STATION.
 *
 * A new patch rather than an edit to an applied one, for the reason
 * AddReadyForPickupStatus records: applied data patches never re-run.
 */
class AddReadyAtStationStatus implements DataPatchInterface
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
        return [AddReadyForPickupStatus::class];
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

        $this->installer->install([DeliveryStatus::READY_AT_STATION]);

        $this->moduleDataSetup->endSetup();

        return $this;
    }
}
