<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\ResourceModel\Tier;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Spartrak\B2bPricing\Model\AssignmentMode;
use Spartrak\B2bPricing\Model\ResourceModel\Tier as TierResource;
use Spartrak\B2bPricing\Model\Tier as TierModel;

class Collection extends AbstractCollection
{
    protected $_idFieldName = 'tier_id';

    protected function _construct(): void
    {
        $this->_init(TierModel::class, TierResource::class);
    }

    /**
     * Every tier an admin can currently put a customer into, in dashboard
     * order.
     *
     * Ties break on tier_id so two tiers left on sort_order 0 keep a stable
     * order between requests — the same reason the homepage's section
     * collection does it.
     */
    public function addActiveFilter(): self
    {
        $this->addFieldToFilter('is_active', 1);
        $this->setOrder('sort_order', self::SORT_ORDER_ASC);
        $this->setOrder('tier_id', self::SORT_ORDER_ASC);

        return $this;
    }

    /**
     * The tiers the nightly recalculation competes over, lowest band first.
     *
     * Ordered by qualify_from so a caller walking the list finds the bands in
     * ascending order; the validator guarantees they do not overlap, so the
     * first match is the only match.
     */
    public function addAutomaticFilter(): self
    {
        $this->addActiveFilter();
        $this->addFieldToFilter('assignment_mode', AssignmentMode::AUTOMATIC);
        $this->setOrder('qualify_from', self::SORT_ORDER_ASC);

        return $this;
    }

    /**
     * Everything except one tier — the set a tier is validated against when
     * it is saved, so it never conflicts with itself.
     */
    public function addExcludeTierFilter(?int $tierId): self
    {
        if ($tierId !== null && $tierId > 0) {
            $this->addFieldToFilter('tier_id', ['neq' => $tierId]);
        }

        return $this;
    }
}
