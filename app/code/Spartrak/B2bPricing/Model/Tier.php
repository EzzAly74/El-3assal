<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model;

use Magento\Framework\Model\AbstractModel;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2bPricing\Model\ResourceModel\Tier as TierResource;

/**
 * One customer tier: a name, an extra percentage discount, and the rule that
 * decides who is in it.
 *
 * Every accessor here returns a definite type. The raw row hands back strings
 * for the decimals and nulls for the optional bounds, and this entity's values
 * end up in a price calculation — "10.00" and 10.0 compare differently often
 * enough that leaving the casting to each caller is how one of them gets it
 * wrong.
 *
 * @method string|null getCode()
 * @method string|null getNameEn()
 * @method string|null getNameAr()
 * @method Tier setCode(string $code)
 */
class Tier extends AbstractModel
{
    protected $_eventPrefix = 'spartrak_b2b_tier';

    protected function _construct(): void
    {
        $this->_init(TierResource::class);
    }

    public function getTierId(): ?int
    {
        $value = $this->getData('tier_id');

        return $value === null ? null : (int) $value;
    }

    public function getDiscountPercent(): float
    {
        return (float) $this->getData('discount_percent');
    }

    public function getAssignmentMode(): string
    {
        $mode = (string) $this->getData('assignment_mode');

        // A row with an unrecognised mode is treated as manual, which is the
        // mode that changes nothing by itself. Falling back to automatic
        // would let a corrupt value start moving customers between tiers.
        return AssignmentMode::isValid($mode) ? $mode : AssignmentMode::MANUAL;
    }

    public function isAutomatic(): bool
    {
        return $this->getAssignmentMode() === AssignmentMode::AUTOMATIC;
    }

    /**
     * Lower bound of the qualifying range, inclusive. Null when the tier is
     * manual or the bound was never set.
     */
    public function getQualifyFrom(): ?float
    {
        $value = $this->getData('qualify_from');

        return $value === null || $value === '' ? null : (float) $value;
    }

    /**
     * Upper bound, exclusive. Null means unbounded — the top tier.
     */
    public function getQualifyTo(): ?float
    {
        $value = $this->getData('qualify_to');

        return $value === null || $value === '' ? null : (float) $value;
    }

    public function isActive(): bool
    {
        return (bool) $this->getData('is_active');
    }

    public function getSortOrder(): int
    {
        return (int) $this->getData('sort_order');
    }

    /**
     * The provisioned customer group for one audience, or null when the tier
     * has not been provisioned yet (a brand-new row, or a group somebody
     * deleted straight out of the database — the foreign key sets this back
     * to NULL rather than taking the tier with it).
     */
    public function getGroupIdFor(string $accountType): ?int
    {
        $value = $this->getData($this->groupField($accountType));

        return $value === null || (int) $value === 0 ? null : (int) $value;
    }

    public function setGroupIdFor(string $accountType, ?int $groupId): self
    {
        $this->setData($this->groupField($accountType), $groupId);

        return $this;
    }

    /**
     * @return string[] both provisioned group ids, skipping the unset ones
     */
    public function getGroupIds(): array
    {
        $ids = [];
        foreach (AccountType::all() as $accountType) {
            $groupId = $this->getGroupIdFor($accountType);
            if ($groupId !== null) {
                $ids[$accountType] = $groupId;
            }
        }

        return $ids;
    }

    private function groupField(string $accountType): string
    {
        return $accountType === AccountType::COMPANY
            ? 'group_company_id'
            : 'group_distributor_id';
    }
}
