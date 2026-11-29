<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Group;

/**
 * THE ONE SEAM BETWEEN IDENTITY AND PRICING.
 *
 * Spartrak_B2b knows what type a customer is and whether they are approved.
 * It does not know, and must not learn, that tiers exist — tiers are a pricing
 * concept and they live in Spartrak_B2bPricing.
 *
 * So GroupResolver asks this question instead: "for an approved customer of
 * this type, is there a more specific group than the base one?" With only
 * Spartrak_B2b installed the answer is always null (NoTierGroupResolver) and
 * approved customers sit in 'B2B Company' / 'B2B Distributor'. Installing
 * Spartrak_B2bPricing supplies a preference that answers with the tier's group
 * — and nothing in this module changes.
 *
 * An interface rather than an event because the answer is a RETURN VALUE the
 * caller cannot proceed without. An observer that may or may not set something
 * on a transport object would make "which group is this customer in?" depend
 * on observer ordering, on the very code path that decides what a customer
 * pays.
 */
interface TierGroupResolverInterface
{
    /**
     * @param int $customerId
     * @param string $accountType One of Spartrak\B2b\Model\AccountType
     * @return int|null The customer group id for this customer's tier, or null
     *                  when they have no tier (or tiers are not installed).
     */
    public function resolveGroupId(int $customerId, string $accountType): ?int;
}
