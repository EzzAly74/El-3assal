<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Customer;

use Magento\Customer\Model\Customer;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Indexer\IndexerRegistry;
use Spartrak\B2b\Model\Group\MembershipChange;

/**
 * Moves every customer out of one customer group and into another, in bulk.
 *
 * WHY THIS IS SET-BASED SQL AND NOT A CustomerRepository LOOP
 * ===========================================================
 * Deleting a tier can move thousands of accounts at once. Loading and saving
 * each one through CustomerRepositoryInterface would be thousands of entity
 * loads, validations and re-saves — minutes of admin request, for a change
 * that is one column on one table.
 *
 * WHAT THAT SKIPS, AND WHY IT IS SAFE HERE
 * ========================================
 * A direct UPDATE does not fire customer_save_before, so Spartrak_B2b's group
 * derivation does not run. That is deliberate: this class is only ever called
 * with the group the derivation would itself have produced — the base B2B
 * group for the customer's own audience. It is the same answer, reached
 * without the round trip.
 *
 * What it must NOT skip is the customer grid, which is a separate flat table
 * and would otherwise keep showing the old group until somebody reindexed. So
 * the moved ids are handed straight to that indexer.
 */
class GroupMover
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly IndexerRegistry $indexerRegistry,
        private readonly MembershipChange $membershipChange
    ) {
    }

    /**
     * @return int[] the customers that were moved
     */
    public function move(int $fromGroupId, int $toGroupId): array
    {
        if ($fromGroupId === $toGroupId || $fromGroupId <= 0 || $toGroupId <= 0) {
            return [];
        }

        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('customer_entity');

        $customerIds = array_map(
            'intval',
            $connection->fetchCol(
                $connection->select()->from($table, 'entity_id')->where('group_id = ?', $fromGroupId)
            )
        );

        if ($customerIds === []) {
            return [];
        }

        $moved = $connection->update($table, ['group_id' => $toGroupId], ['entity_id IN (?)' => $customerIds]);

        $this->afterMove($customerIds, $moved);

        return $customerIds;
    }

    /**
     * Put these specific customers in this group.
     *
     * The other half of the same job: move() knows the group it is emptying,
     * this one knows the customers it is moving. Both write one statement and
     * then tell the grid indexer, for the reasons in the class note.
     *
     * @param int[] $customerIds
     */
    public function assign(array $customerIds, int $groupId): void
    {
        $customerIds = array_values(array_unique(array_filter(array_map('intval', $customerIds))));

        if ($customerIds === [] || $groupId <= 0) {
            return;
        }

        $moved = $this->resourceConnection->getConnection()->update(
            $this->resourceConnection->getTableName('customer_entity'),
            ['group_id' => $groupId],
            ['entity_id IN (?)' => $customerIds]
        );

        $this->afterMove($customerIds, $moved);
    }

    /**
     * What a move owes the rest of the system. These statements bypass the
     * customer model, so nothing else will: the admin grid is refreshed, and
     * the membership token is renewed (Spartrak_B2b's MembershipChange) so a
     * moved customer who is browsing right now sees their new prices on the
     * next page view rather than at their next sign-in.
     *
     * @param int[] $customerIds
     */
    private function afterMove(array $customerIds, int $moved): void
    {
        if ($moved > 0) {
            $this->membershipChange->record();
        }

        $this->reindexGrid($customerIds);
    }

    /**
     * A grid that cannot be reindexed is a stale grid, not a lost customer —
     * the move itself has already committed. Invalidating lets cron finish
     * the job instead of failing the admin's action.
     *
     * @param int[] $customerIds
     */
    private function reindexGrid(array $customerIds): void
    {
        $indexer = $this->indexerRegistry->get(Customer::CUSTOMER_GRID_INDEXER_ID);

        try {
            $indexer->reindexList($customerIds);
        } catch (\Throwable $e) {
            $indexer->invalidate();
        }
    }
}
