<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Tier;

use Spartrak\B2b\Model\Group\TierGroupResolverInterface;
use Spartrak\B2bPricing\Model\ResourceModel\TierAssignment;

/**
 * This module's answer to Spartrak_B2b's one question: does this approved
 * customer belong in a tier's group rather than the base one?
 *
 * Registered as the preference for TierGroupResolverInterface in etc/di.xml,
 * which replaces Spartrak_B2b's own "no, there are no tiers" null object.
 * That swap is the entire integration between the two modules.
 *
 * WHY prime() EXISTS
 * ==================
 * The derivation in Spartrak_B2b takes one customer at a time, which is
 * right for a save and wrong for the nightly recalculation: ten thousand
 * customers would be ten thousand queries. prime() loads them all in one,
 * into the same per-request cache resolveGroupId() reads — so the bulk path
 * reuses the single-customer rule instead of reimplementing it.
 *
 * The cache also pays for itself on an ordinary save: a single admin save can
 * run the derivation more than once, and a mass approval runs it once per
 * customer. Nothing in a request both assigns a tier and then asks about it
 * again, so a stale entry is not reachable.
 */
class TierGroupResolver implements TierGroupResolverInterface
{
    /** @var array<int, array<string, int|null>> customer id => audience => group id */
    private array $resolved = [];

    public function __construct(
        private readonly TierAssignment $assignments
    ) {
    }

    /**
     * @inheritDoc
     */
    public function resolveGroupId(int $customerId, string $accountType): ?int
    {
        if (!array_key_exists($customerId, $this->resolved)) {
            $this->prime([$customerId]);
        }

        return $this->resolved[$customerId][$accountType] ?? null;
    }

    /**
     * Load many customers' tier groups in one query, REPLACING anything
     * already cached for them.
     *
     * Refreshing rather than filling gaps is the point. Every caller of
     * prime() is about to act on memberships it has just written — the mass
     * assignment and the nightly recalculation both write first and sync
     * groups second — so an entry cached earlier in the same request is
     * exactly the stale answer that would put a customer in the group they
     * were in before the admin pressed the button.
     *
     * Customers with no tier are cached as an empty row, so a later lookup
     * for them does not fall through and query again. For a recalculation
     * where most customers have no tier, that is most of the saving.
     *
     * @param int[] $customerIds
     */
    public function prime(array $customerIds): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $customerIds))));

        if ($ids === []) {
            return;
        }

        $map = $this->assignments->groupMapFor($ids);

        foreach ($ids as $customerId) {
            $this->resolved[$customerId] = $map[$customerId] ?? [];
        }
    }
}
