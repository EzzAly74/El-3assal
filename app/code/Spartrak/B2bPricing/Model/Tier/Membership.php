<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Tier;

use Magento\Framework\Exception\LocalizedException;
use Spartrak\B2bPricing\Model\Customer\GroupSync;
use Spartrak\B2bPricing\Model\ResourceModel\TierAssignment;

/**
 * Putting customers into a tier by hand, and taking them out.
 *
 * Membership and customer group always move together. A row in
 * spartrak_b2b_tier_customer that is not reflected in customer_entity.group_id
 * is a customer the admin believes is on gold prices and the price index
 * believes is not — so every write here is followed by a group sync, and
 * there is no public way to do one without the other.
 *
 * MANUAL ASSIGNMENTS ARE FLAGGED, AND THAT FLAG IS LOAD-BEARING
 * =============================================================
 * Everything assigned here is written with is_manual = 1, which is what the
 * nightly recalculation checks before it touches a row. Without it the first
 * cron run after an admin hand-picks a strategic account would quietly undo
 * the decision, and the only person who would notice is the customer whose
 * discount disappeared.
 */
class Membership
{
    public function __construct(
        private readonly TierAssignment $assignments,
        private readonly GroupSync $groupSync
    ) {
    }

    /**
     * @param int[] $customerIds
     * @return int how many customers changed customer group as a result
     * @throws LocalizedException
     */
    public function assign(int $tierId, array $customerIds, ?int $adminUserId): int
    {
        if ($tierId <= 0) {
            throw new LocalizedException(__('Choose a tier to assign these customers to.'));
        }

        $this->assignments->assign($tierId, $customerIds, true, $adminUserId);

        return $this->groupSync->sync($customerIds);
    }

    /**
     * Take these customers out of whatever tier they are in.
     *
     * They keep their business account: the group sync puts them back in the
     * base group for their own audience, not in retail.
     *
     * @param int[] $customerIds
     * @return int how many customers changed customer group as a result
     * @throws LocalizedException
     */
    public function remove(array $customerIds): int
    {
        $this->assignments->unassign($customerIds);

        return $this->groupSync->sync($customerIds);
    }
}
