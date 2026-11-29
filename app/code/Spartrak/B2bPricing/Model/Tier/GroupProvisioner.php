<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Tier;

use Magento\Framework\Exception\LocalizedException;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\Group\BaseGroups;
use Spartrak\B2b\Model\Group\GroupCode;
use Spartrak\B2b\Model\Group\ManagedGroups;
use Spartrak\B2bPricing\Model\Customer\GroupMover;
use Spartrak\B2bPricing\Model\Tier;

/**
 * Keeps a tier's pair of customer groups in step with the tier itself.
 *
 * Every tier owns two: 'B2B Company-{code}' and 'B2B Distributor-{code}'.
 * They exist because the PRICE of a product is per customer group — that is
 * the only axis catalog_product_index_price has — so a tier that did not
 * provision groups would be a discount with nowhere to live.
 *
 * Three states this has to survive, not just the happy one:
 *
 *   a NEW tier            both group ids are null → create both
 *   a RENAMED tier        the codes no longer match → rename both in place,
 *                         so every member keeps their group and their orders
 *                         keep pointing at the same id
 *   a group DELETED by
 *   hand in the database  the foreign key set the tier's id back to NULL →
 *                         adopt an existing group with the right code if one
 *                         is there, otherwise create it again
 *
 * Renaming rather than recreating matters: a new group id would mean every
 * member silently dropping to a different group, and historical orders
 * pointing at a group that no longer exists.
 */
class GroupProvisioner
{
    public function __construct(
        private readonly ManagedGroups $managedGroups,
        private readonly BaseGroups $baseGroups,
        private readonly GroupMover $groupMover
    ) {
    }

    /**
     * Make the groups match the tier.
     *
     * @return bool whether the TIER's own data changed and needs saving again
     * @throws LocalizedException
     */
    public function syncFor(Tier $tier): bool
    {
        $code = (string) $tier->getCode();
        $changed = false;

        foreach (AccountType::all() as $accountType) {
            $wantedCode = GroupCode::forTier($accountType, $code);
            $groupId = $tier->getGroupIdFor($accountType);
            $currentCode = $groupId === null ? null : $this->managedGroups->codeOf($groupId);

            if ($currentCode === null) {
                // Never provisioned, or the group was removed behind our
                // back. Adopt one that already carries the right code before
                // making another — otherwise a reinstall would leave two
                // groups fighting over the same name.
                $groupId = $this->managedGroups->findByCode($wantedCode)
                    ?? $this->managedGroups->create($wantedCode);

                $tier->setGroupIdFor($accountType, $groupId);
                $changed = true;

                continue;
            }

            if ($currentCode !== $wantedCode) {
                $this->managedGroups->rename($groupId, $wantedCode);
            }
        }

        return $changed;
    }

    /**
     * Retire a tier's groups, moving whoever is in them back to the base
     * group for their own audience first.
     *
     * The order is the whole point. Magento's own group delete reassigns
     * leftover members to the DEFAULT retail group, so deleting
     * 'B2B Distributor-gold' without this step would take a gold distributor
     * all the way down to retail pricing — not back to plain distributor
     * pricing, which is what losing a tier should mean.
     *
     * @throws LocalizedException
     */
    public function removeFor(Tier $tier): void
    {
        foreach (AccountType::all() as $accountType) {
            $groupId = $tier->getGroupIdFor($accountType);
            if ($groupId === null) {
                continue;
            }

            $this->groupMover->move($groupId, $this->baseGroups->idFor($accountType));
            $this->managedGroups->delete($groupId);

            $tier->setGroupIdFor($accountType, null);
        }
    }
}
