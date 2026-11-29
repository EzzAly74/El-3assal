<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model;

use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Spartrak\B2bPricing\Model\ResourceModel\Tier as TierResource;
use Spartrak\B2bPricing\Model\ResourceModel\Tier\CollectionFactory as TierCollectionFactory;
use Spartrak\B2bPricing\Model\Tier\GroupProvisioner;
use Spartrak\B2bPricing\Model\Tier\Validator;

/**
 * Load, save and delete a tier — and keep its two customer groups in step.
 *
 * WHY PROVISIONING LIVES BEHIND THE REPOSITORY AND NOT IN THE CONTROLLER
 * =====================================================================
 * A tier without its groups has no prices, and a group without its tier is an
 * orphan an admin cannot delete. The two have to move together, and the save
 * path is the only place that can guarantee it — the admin controller is one
 * caller, the recalculation cron and any future import are others, and none
 * of them should have to remember.
 *
 * Validation sits here for the same reason: the UI component declares the
 * same rules, but a UI validator is a convenience, not a control
 * (CLAUDE.md §17). Everything that must hold is re-checked where the write
 * actually happens.
 *
 * Like Spartrak_Homepage's repositories, this is deliberately not a
 * SearchCriteria @api repository: the entity has no REST or GraphQL surface,
 * and the several hundred lines of SearchResults plumbing would be called by
 * nothing. What it IS for is one owner of load/save/delete that converts
 * resource-model failures into typed exceptions.
 */
class TierRepository
{
    public function __construct(
        private readonly TierResource $resource,
        private readonly TierFactory $tierFactory,
        private readonly TierCollectionFactory $collectionFactory,
        private readonly Validator $validator,
        private readonly GroupProvisioner $groupProvisioner
    ) {
    }

    /**
     * @throws NoSuchEntityException
     */
    public function getById(int $tierId): Tier
    {
        $tier = $this->tierFactory->create();
        $this->resource->load($tier, $tierId);

        if (!$tier->getId()) {
            throw new NoSuchEntityException(__('No B2B tier exists with ID "%1".', $tierId));
        }

        return $tier;
    }

    public function getByCode(string $code): ?Tier
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }

        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('code', $code);
        $collection->setPageSize(1);

        /** @var Tier $tier */
        $tier = $collection->getFirstItem();

        return $tier->getId() ? $tier : null;
    }

    /**
     * Validate, persist, then make the customer groups match.
     *
     * The order matters. Provisioning writes the two group ids back onto the
     * tier, so it needs a saved tier with an id; and it must not run at all
     * for a tier the validator rejected, or a typo'd code would leave two
     * permanent customer groups behind.
     *
     * The second save is what stores the group ids. It is cheap (one row) and
     * only happens when provisioning actually changed something.
     *
     * @throws CouldNotSaveException
     * @throws LocalizedException
     */
    public function save(Tier $tier): Tier
    {
        $this->validator->validate($tier);

        $this->persist($tier);

        if ($this->groupProvisioner->syncFor($tier)) {
            $this->persist($tier);
        }

        return $tier;
    }

    /**
     * Remove the tier, its members' groups and its two customer groups.
     *
     * Members move to the base B2B group of their own audience BEFORE the
     * groups go: Magento's own group delete would drop them into the default
     * retail group, so a distributor would silently stop getting distributor
     * prices. The membership rows themselves go with the tier, by foreign key.
     *
     * @throws CouldNotDeleteException
     */
    public function delete(Tier $tier): void
    {
        try {
            $this->groupProvisioner->removeFor($tier);
            $this->resource->delete($tier);
        } catch (\Exception $exception) {
            throw new CouldNotDeleteException(
                __('The B2B tier could not be deleted: %1', $exception->getMessage()),
                $exception
            );
        }
    }

    /**
     * @throws NoSuchEntityException
     * @throws CouldNotDeleteException
     */
    public function deleteById(int $tierId): void
    {
        $this->delete($this->getById($tierId));
    }

    /**
     * @throws CouldNotSaveException
     */
    private function persist(Tier $tier): void
    {
        try {
            $this->resource->save($tier);
        } catch (\Exception $exception) {
            throw new CouldNotSaveException(
                __('The B2B tier could not be saved: %1', $exception->getMessage()),
                $exception
            );
        }
    }
}
