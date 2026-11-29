<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Group;

use Magento\Customer\Api\Data\GroupInterface;
use Magento\Customer\Api\Data\GroupInterfaceFactory;
use Magento\Customer\Api\GroupManagementInterface;
use Magento\Customer\Api\GroupRepositoryInterface;
use Magento\Customer\Model\ResourceModel\Group\CollectionFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * Create, find, rename and delete the customer groups the B2B modules own.
 *
 * One class, because these four operations share two things that must not be
 * re-decided per caller: where a new group's tax class comes from, and when
 * the protection plugin is allowed to stand down. BaseGroups uses it for the
 * two base groups; Spartrak_B2bPricing's GroupProvisioner uses it for every
 * tier's pair.
 *
 * WHY THE LOOKUP IS A DIRECT COLLECTION READ AND NOT GroupRepository::getList()
 * ============================================================================
 * GroupInterface::getCode() maps to the customer_group_code COLUMN, and the
 * repository's search-criteria field mapping has not been stable across minor
 * versions. A pricing lookup is the wrong place to depend on that:
 * addFieldToFilter() on the real column name is one query and cannot drift.
 * Every WRITE still goes through the repository, so group events, cache
 * invalidation and validation all run normally.
 */
class ManagedGroups
{
    public function __construct(
        private readonly CollectionFactory $groupCollectionFactory,
        private readonly GroupRepositoryInterface $groupRepository,
        private readonly GroupInterfaceFactory $groupFactory,
        private readonly GroupManagementInterface $groupManagement,
        private readonly ManagedGroupGuard $guard
    ) {
    }

    public function findByCode(string $code): ?int
    {
        $collection = $this->groupCollectionFactory->create();
        $collection->addFieldToFilter('customer_group_code', $code);
        $collection->setPageSize(1);

        $id = $collection->getFirstItem()->getId();

        return $id === null ? null : (int) $id;
    }

    public function codeOf(int $groupId): ?string
    {
        $collection = $this->groupCollectionFactory->create();
        $collection->addFieldToFilter('customer_group_id', $groupId);
        $collection->setPageSize(1);

        $code = $collection->getFirstItem()->getCode();

        return $code === null ? null : (string) $code;
    }

    /**
     * The tax class comes from the store's DEFAULT customer group rather than
     * being invented: a brand-new group defaults to tax class 0, which is not
     * a real class, and the first B2B order would then be taxed differently
     * from every retail order for no reason anybody could find. Copying the
     * retail class means B2B starts out behaving exactly like retail, and an
     * admin who wants a different one sets it on Magento's own Customer
     * Groups screen — which the protection plugin deliberately still allows.
     *
     * @throws LocalizedException
     */
    public function create(string $code): int
    {
        /** @var GroupInterface $group */
        $group = $this->groupFactory->create();
        $group->setCode($code);
        $group->setTaxClassId((int) $this->groupManagement->getDefaultGroup(null)->getTaxClassId());

        return (int) $this->groupRepository->save($group)->getId();
    }

    /**
     * @throws LocalizedException
     * @throws NoSuchEntityException
     */
    public function rename(int $groupId, string $newCode): void
    {
        $group = $this->groupRepository->getById($groupId);

        if ((string) $group->getCode() === $newCode) {
            return;
        }

        $group->setCode($newCode);

        $this->guard->allow(fn (): GroupInterface => $this->groupRepository->save($group));
    }

    /**
     * Delete a managed group.
     *
     * The caller is responsible for moving its members somewhere sensible
     * FIRST. Magento's own group delete reassigns whoever is left to the
     * default retail group, which for a distributor means silently losing
     * distributor pricing — so "somewhere sensible" is never "let Magento
     * decide".
     *
     * @throws LocalizedException
     */
    public function delete(int $groupId): void
    {
        $this->guard->allow(function () use ($groupId): void {
            try {
                $this->groupRepository->deleteById($groupId);
            } catch (NoSuchEntityException $e) {
                // Already gone. Deleting a tier whose group an admin removed
                // by hand should finish the job, not fail half-way.
                return;
            }
        });
    }
}
