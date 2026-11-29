<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Spartrak\B2bPricing\Model\QualifyingMetric;

/**
 * What each business customer has traded, measured once for everybody.
 *
 * WHY IT IS A LEFT JOIN AND NOT A FILTER ON sales_order
 * =====================================================
 * Driving the query from sales_order would return only customers who have
 * ordered — and the recalculation needs the others just as much. A customer
 * whose last qualifying order has aged out of the window has to come back
 * with ZERO so the run can DEMOTE them; omit them and a tier becomes
 * something you can only ever climb.
 *
 * WHY base_grand_total
 * ====================
 * grand_total is in whatever currency the order was placed in. Summing it
 * would measure a customer ordering in a second presentment currency on a
 * different scale from everybody else, and the tier bands an admin typed are
 * in one currency.
 */
class CustomerMetric
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    /**
     * @param int[] $groupIds customer groups to measure — the B2B ones
     * @param string[] $states order states that count
     * @return array<int, float> customer id => metric, including zeros
     */
    public function forGroups(array $groupIds, string $metric, int $windowMonths, array $states): array
    {
        $groupIds = array_values(array_filter(array_map('intval', $groupIds)));

        if ($groupIds === [] || $states === []) {
            return [];
        }

        $connection = $this->resourceConnection->getConnection();

        $orderConditions = [
            'so.customer_id = ce.entity_id',
            $connection->quoteInto('so.state IN (?)', $states),
        ];

        if ($windowMonths > 0) {
            $orderConditions[] = $connection->quoteInto(
                'so.created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? MONTH)',
                $windowMonths,
                \Zend_Db::INT_TYPE
            );
        }

        $expression = $metric === QualifyingMetric::ORDER_COUNT
            ? 'COUNT(so.entity_id)'
            : 'COALESCE(SUM(so.base_grand_total), 0)';

        $select = $connection->select()
            ->from(
                ['ce' => $this->resourceConnection->getTableName('customer_entity')],
                ['entity_id']
            )
            ->joinLeft(
                ['so' => $this->resourceConnection->getTableName('sales_order')],
                implode(' AND ', $orderConditions),
                ['metric' => new \Zend_Db_Expr($expression)]
            )
            ->where('ce.group_id IN (?)', $groupIds, \Zend_Db::INT_TYPE)
            ->group('ce.entity_id');

        $metrics = [];

        foreach ($connection->fetchAll($select) as $row) {
            $metrics[(int) $row['entity_id']] = (float) $row['metric'];
        }

        return $metrics;
    }
}
