<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Group;

use Magento\Customer\Api\GroupManagementInterface;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\ApplicationStatus;

/**
 * THE one rule that turns (account type, approval status, tier) into a
 * customer group id. Nothing else in the project is allowed to decide this.
 *
 * It takes scalars rather than a CustomerInterface on purpose. The derivation
 * has to run from three different places — the save observer (which holds a
 * Magento\Customer\Model\Customer), the application reviewer (which holds a
 * CustomerInterface) and the tier recalculation in Spartrak_B2bPricing (which
 * holds nothing but ids out of an aggregate query). A signature of plain
 * values serves all three, is trivially unit-testable, and keeps the rule from
 * being re-implemented "just for this one caller".
 *
 * WHAT NULL MEANS
 * ===============
 * null is "this module does not manage this customer's group — leave it
 * exactly as it is". That is the answer for every retail shopper, and it is
 * what stops the derivation from dragging a customer an admin has deliberately
 * placed in a wholesale or staff group back into General on their next save.
 */
class GroupResolver
{
    public function __construct(
        private readonly BaseGroups $baseGroups,
        private readonly TierGroupResolverInterface $tierGroups,
        private readonly GroupManagementInterface $groupManagement,
        private readonly LoggerInterface $logger,
        private readonly ManagedGroups $managedGroups
    ) {
    }

    /**
     * The group for a customer who has NO account type, given the group they
     * sit in now.
     *
     * null — leave it alone — for every ordinary retail shopper and for any
     * group an admin chose by hand (wholesale, staff). The one exception is a
     * customer with no account type still sitting in a group this module
     * manages ("B2B Company", "B2B Distributor" or a tier group): that is a
     * business account that was cancelled (Application\Cancellation) or whose
     * type an admin cleared, and keeping the group would keep business prices
     * for somebody who is no longer a business customer. They go to the
     * store's default group, the same place a pending applicant shops from.
     *
     * The caller only asks when the type was explicitly cleared on the record
     * being saved (DeriveCustomerGroup), so a retail shopper's own saves cost
     * nothing.
     */
    public function retailFallback(?int $currentGroupId, ?int $storeId): ?int
    {
        if ($currentGroupId === null) {
            return null;
        }

        $code = $this->managedGroups->codeOf($currentGroupId);

        if ($code === null || !GroupCode::isManaged($code)) {
            return null;
        }

        return $this->retailGroupId($storeId);
    }

    /**
     * @param string|null $accountType  Spartrak\B2b\Model\AccountType value, or null for retail
     * @param string|null $status       Spartrak\B2b\Model\ApplicationStatus value
     * @param int|null    $customerId   null for an account being created
     * @param int|null    $storeId      the customer's store, for the retail fallback group
     * @return int|null                 the group id to force, or null to leave the group alone
     */
    public function resolve(
        ?string $accountType,
        ?string $status,
        ?int $customerId,
        ?int $storeId
    ): ?int {
        if (!AccountType::isB2b($accountType)) {
            return null;
        }

        // Pending and rejected applicants shop at retail prices. They are
        // customers either way, and there is no revenue in locking somebody out
        // of the catalogue while their paperwork is read.
        if ($status !== ApplicationStatus::APPROVED) {
            return $this->retailGroupId($storeId);
        }

        $tierGroupId = $customerId === null
            ? null
            : $this->tierGroups->resolveGroupId($customerId, $accountType);

        return $tierGroupId ?? $this->baseGroups->idFor($accountType);
    }

    /**
     * The group a B2B applicant falls back to before approval, and returns to
     * if they are ever rejected.
     *
     * Magento's own default group for the store, so a shop that has renamed or
     * replaced General keeps working. If the store id is unusable we fall back
     * to the global default rather than throwing: refusing to save a customer
     * because a store row is odd would be a far worse failure than putting them
     * in the default group.
     */
    private function retailGroupId(?int $storeId): int
    {
        try {
            return (int) $this->groupManagement->getDefaultGroup($storeId)->getId();
        } catch (LocalizedException $e) {
            $this->logger->warning(
                'Spartrak_B2b: no default customer group for store ' . var_export($storeId, true)
                . '; falling back to the global default.',
                ['exception' => $e]
            );

            return (int) $this->groupManagement->getDefaultGroup(null)->getId();
        }
    }
}
