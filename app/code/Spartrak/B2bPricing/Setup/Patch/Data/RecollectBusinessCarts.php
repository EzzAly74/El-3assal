<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Spartrak\B2b\Model\Group\GroupCode;

/**
 * Re-totals every open business cart once.
 *
 * Until etc/catalog_attributes.xml put the audience prices on cart lines, a
 * tiered business cart was totalled from the LIST price (10% off 500 = 450
 * instead of 10% off 350 = 315), and the stored totals keep that figure until
 * something re-collects them. Magento's own flag does exactly that:
 * Quote::_afterLoad() re-collects and saves a quote whose
 * `trigger_recollect` is 1 the next time it is loaded — the same flag core
 * raises when a catalog price rule or a product's price changes.
 *
 * One UPDATE, active quotes of B2B customer groups only (GroupCode's
 * prefixes); retail carts are not touched.
 */
class RecollectBusinessCarts implements DataPatchInterface
{
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup
    ) {
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }

    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();

        $groupIds = $connection->fetchCol(
            $connection->select()
                ->from($this->moduleDataSetup->getTable('customer_group'), ['customer_group_id'])
                ->where('customer_group_code LIKE ?', GroupCode::COMPANY_BASE . '%')
                ->orWhere('customer_group_code LIKE ?', GroupCode::DISTRIBUTOR_BASE . '%')
        );

        if ($groupIds === []) {
            return $this;
        }

        $connection->update(
            $this->moduleDataSetup->getTable('quote'),
            ['trigger_recollect' => 1],
            ['is_active = ?' => 1, 'customer_group_id IN (?)' => array_map('intval', $groupIds)]
        );

        return $this;
    }
}
