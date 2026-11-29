<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\ResourceModel\Assignment\Grid;

use Spartrak\B2b\Model\ApplicationStatus;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\B2b\Model\ResourceModel\Application\Grid\Collection as ApplicationCollection;

/**
 * The assignment screen's rows: the application queue, narrowed again to the
 * customers who are actually APPROVED.
 *
 * A pending applicant has no business pricing yet, so putting them in a tier
 * would be assigning a discount to an account that cannot use it — and then
 * silently activating it the moment somebody approved them, which is not a
 * decision anyone made.
 *
 * Extending the application collection rather than rebuilding it keeps one
 * definition of "this row is a B2B customer", including the guard against
 * customer_grid_flat not having been reindexed yet.
 */
class Collection extends ApplicationCollection
{
    /**
     * @inheritDoc
     */
    protected function _initSelect()
    {
        parent::_initSelect();

        if (!$this->hasGridColumn(Attributes::STATUS)) {
            return $this;
        }

        $this->getSelect()->where(
            'main_table.' . Attributes::STATUS . ' = ?',
            ApplicationStatus::APPROVED
        );

        return $this;
    }
}
