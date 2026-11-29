<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\ResourceModel\Application\Grid;

use Magento\Customer\Model\ResourceModel\Grid\Collection as CustomerGridCollection;
use Spartrak\B2b\Model\Customer\Attributes;

/**
 * The B2B application queue: the customer grid, narrowed to the rows that
 * carry an account type.
 *
 * WHY THERE IS NO spartrak_b2b_application TABLE
 * ==============================================
 * An application is not a thing that exists beside a customer — it IS the
 * customer, plus the fields they submitted. A separate table would duplicate
 * the identity, need its own indexing to stay searchable, and immediately
 * raise the question of what happens when the two disagree. Extending the
 * customer grid collection means the queue is backed by customer_grid_flat,
 * already built, already indexed, already searchable, at no extra cost.
 *
 * THE COLUMN GUARD
 * ================
 * customer_grid_flat is rebuilt by the customer_grid indexer, so the
 * b2b_account_type column does not exist between `setup:upgrade` and the next
 * reindex. Filtering on a column that is not there would take the admin page
 * down with an SQL error on a brand-new deploy — the exact moment somebody is
 * most likely to be looking at it. So the filter is applied only once the
 * column is present; until then the queue shows every customer, which is
 * visibly odd rather than broken, and the README says to reindex.
 */
class Collection extends CustomerGridCollection
{
    /**
     * @inheritDoc
     */
    protected function _initSelect()
    {
        parent::_initSelect();

        if (!$this->hasGridColumn(Attributes::ACCOUNT_TYPE)) {
            return $this;
        }

        $this->getSelect()->where(
            'main_table.' . Attributes::ACCOUNT_TYPE . ' IS NOT NULL AND main_table.'
            . Attributes::ACCOUNT_TYPE . " != ''"
        );

        return $this;
    }

    /**
     * Protected rather than private because Spartrak_B2bPricing's assignment
     * grid extends this collection and narrows it further — and it needs the
     * same guard for the same reason, on a different column.
     */
    protected function hasGridColumn(string $column): bool
    {
        return $this->getConnection()->tableColumnExists($this->getMainTable(), $column);
    }
}
