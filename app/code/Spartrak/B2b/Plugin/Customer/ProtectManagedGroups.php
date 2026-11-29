<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Plugin\Customer;

use Magento\Customer\Api\Data\GroupInterface;
use Magento\Customer\Api\GroupRepositoryInterface;
use Magento\Customer\Model\ResourceModel\Group\CollectionFactory;
use Magento\Framework\Exception\LocalizedException;
use Spartrak\B2b\Model\Group\GroupCode;
use Spartrak\B2b\Model\Group\ManagedGroupGuard;

/**
 * Stops an admin from deleting a B2B group, or renaming it out of the naming
 * scheme the pricing engine depends on.
 *
 * WHAT WOULD HAPPEN WITHOUT THIS
 * ==============================
 * Spartrak_B2bPricing's index modifier finds the rows it must rewrite by
 * customer group. Deleting 'B2B Distributor' from Magento's Customer Groups
 * screen would move every approved distributor into the default group — and
 * they would quietly start paying retail prices, with nothing in the admin
 * saying why. Renaming it would do the same thing while the group still sits
 * there looking correct.
 *
 * WHAT IS DELIBERATELY STILL ALLOWED
 * ==================================
 * The TAX CLASS. That is a real tax decision, Magento's own screen is the
 * right place to make it, and nothing in the pricing chain reads it. Blocking
 * every edit would be easier to write and would force an admin to ask a
 * developer to set a tax class.
 *
 * The lookup goes through the group COLLECTION rather than the repository this
 * plugin is attached to: injecting GroupRepositoryInterface into its own
 * plugin is a circular dependency, and the interceptor would recurse.
 */
class ProtectManagedGroups
{
    public function __construct(
        private readonly CollectionFactory $groupCollectionFactory,
        private readonly ManagedGroupGuard $guard
    ) {
    }

    /**
     * @throws LocalizedException
     */
    public function beforeDelete(GroupRepositoryInterface $subject, GroupInterface $group): array
    {
        $this->refuseIfManaged((string) $group->getCode());

        return [$group];
    }

    /**
     * @throws LocalizedException
     */
    public function beforeDeleteById(GroupRepositoryInterface $subject, $id): array
    {
        $code = $this->storedCode((int) $id);
        if ($code !== null) {
            $this->refuseIfManaged($code);
        }

        return [$id];
    }

    /**
     * @throws LocalizedException
     */
    public function beforeSave(GroupRepositoryInterface $subject, GroupInterface $group): array
    {
        if ($this->guard->isSuspended()) {
            return [$group];
        }

        $id = $group->getId();
        if ($id === null) {
            // A new group. Creating one called "B2B Company" by hand is
            // harmless: BaseGroups would simply find it instead of creating
            // it, which is the same outcome.
            return [$group];
        }

        $storedCode = $this->storedCode((int) $id);
        $newCode = (string) $group->getCode();

        if ($storedCode !== null && GroupCode::isManaged($storedCode) && $storedCode !== $newCode) {
            throw new LocalizedException(
                __(
                    'The customer group "%1" is managed by the B2B modules and cannot be renamed. '
                    . 'Rename the tier instead, under B2B > Tiers.',
                    $storedCode
                )
            );
        }

        return [$group];
    }

    /**
     * @throws LocalizedException
     */
    private function refuseIfManaged(string $code): void
    {
        if ($this->guard->isSuspended() || !GroupCode::isManaged($code)) {
            return;
        }

        throw new LocalizedException(
            __(
                'The customer group "%1" is managed by the B2B modules and cannot be deleted here. '
                . 'Deleting it would move every approved business customer in it back to retail prices. '
                . 'Delete the tier under B2B > Tiers instead.',
                $code
            )
        );
    }

    /**
     * Deliberately NOT ManagedGroups::codeOf(), which does the same thing.
     *
     * ManagedGroups injects GroupRepositoryInterface, and this class is a
     * PLUGIN on that interface — depending on it here would make the
     * interceptor depend on itself, and the object manager would recurse
     * until the request died. The duplicated three lines are the cost of the
     * plugin having no path back to the thing it decorates.
     */
    private function storedCode(int $groupId): ?string
    {
        $collection = $this->groupCollectionFactory->create();
        $collection->addFieldToFilter('customer_group_id', $groupId);
        $collection->setPageSize(1);

        $code = $collection->getFirstItem()->getCode();

        return $code === null ? null : (string) $code;
    }
}
