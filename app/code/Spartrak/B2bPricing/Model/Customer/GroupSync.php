<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Customer;

use Magento\Customer\Model\Customer;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\B2b\Model\Group\GroupResolver;
use Spartrak\B2bPricing\Model\Tier\TierGroupResolver;

/**
 * Brings a set of customers' groups back in line with their account type,
 * approval status and tier — in bulk.
 *
 * WHY THIS DOES NOT LOOP OVER CustomerRepositoryInterface
 * =======================================================
 * Spartrak_B2b derives a customer's group on every save, which is exactly
 * right for a save. It is exactly wrong for a tier recalculation that can
 * touch thousands of accounts at once: each repository save is an entity
 * load, a validation pass and a write, so ten thousand customers would be a
 * cron nobody lets run to the end.
 *
 * The rule itself is NOT reimplemented here. GroupResolver::resolve() takes
 * plain scalars precisely so this path can feed it from one aggregate query
 * — same rule, same class, one statement instead of ten thousand.
 *
 * THREE QUERIES, WHATEVER THE SIZE
 * ================================
 *   1. the tier groups for every customer in the set (prime)
 *   2. their type, status, store and current group
 *   3. one UPDATE per DESTINATION group — at most as many as there are B2B
 *      groups, not as many as there are customers
 */
class GroupSync
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly EavConfig $eavConfig,
        private readonly GroupResolver $groupResolver,
        private readonly TierGroupResolver $tierGroupResolver,
        private readonly GroupMover $groupMover
    ) {
    }

    /**
     * @param int[] $customerIds
     * @return int how many customers actually changed group
     * @throws LocalizedException
     */
    public function sync(array $customerIds): int
    {
        $customerIds = array_values(array_unique(array_filter(array_map('intval', $customerIds))));

        if ($customerIds === []) {
            return 0;
        }

        // One query for every tier lookup the resolver is about to make.
        $this->tierGroupResolver->prime($customerIds);

        $byTargetGroup = [];

        foreach ($this->facts($customerIds) as $row) {
            $targetGroupId = $this->groupResolver->resolve(
                $row['account_type'],
                $row['status'],
                (int) $row['entity_id'],
                $row['store_id'] === null ? null : (int) $row['store_id']
            );

            // null means "not a managed customer" — a retail shopper whose
            // group is none of this module's business.
            if ($targetGroupId === null || $targetGroupId === (int) $row['group_id']) {
                continue;
            }

            $byTargetGroup[$targetGroupId][] = (int) $row['entity_id'];
        }

        $moved = 0;

        foreach ($byTargetGroup as $groupId => $ids) {
            $this->groupMover->assign($ids, (int) $groupId);
            $moved += count($ids);
        }

        return $moved;
    }

    /**
     * Type, status, store and current group for each customer, in one query.
     *
     * @param int[] $customerIds
     * @return array<int, array<string, mixed>>
     * @throws LocalizedException
     */
    private function facts(array $customerIds): array
    {
        $connection = $this->resourceConnection->getConnection();
        $valueTable = $this->resourceConnection->getTableName('customer_entity_varchar');

        $typeAttributeId = $this->attributeId(Attributes::ACCOUNT_TYPE);
        $statusAttributeId = $this->attributeId(Attributes::STATUS);

        $select = $connection->select()
            ->from(
                ['ce' => $this->resourceConnection->getTableName('customer_entity')],
                ['entity_id', 'store_id', 'group_id']
            )
            ->joinLeft(
                ['at' => $valueTable],
                $connection->quoteInto(
                    'at.entity_id = ce.entity_id AND at.attribute_id = ?',
                    $typeAttributeId,
                    \Zend_Db::INT_TYPE
                ),
                ['account_type' => 'at.value']
            )
            ->joinLeft(
                ['st' => $valueTable],
                $connection->quoteInto(
                    'st.entity_id = ce.entity_id AND st.attribute_id = ?',
                    $statusAttributeId,
                    \Zend_Db::INT_TYPE
                ),
                ['status' => 'st.value']
            )
            ->where('ce.entity_id IN (?)', $customerIds, \Zend_Db::INT_TYPE);

        return $connection->fetchAll($select);
    }

    /**
     * @throws LocalizedException an install whose attributes are missing is
     *         broken, and treating every customer as retail would quietly
     *         strip business pricing from the whole shop rather than say so.
     */
    private function attributeId(string $code): int
    {
        $attributeId = (int) $this->eavConfig->getAttribute(Customer::ENTITY, $code)->getId();

        if ($attributeId <= 0) {
            throw new LocalizedException(
                __('The customer attribute "%1" does not exist. Run setup:upgrade.', $code)
            );
        }

        return $attributeId;
    }
}
