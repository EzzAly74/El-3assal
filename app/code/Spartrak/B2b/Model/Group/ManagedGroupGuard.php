<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Group;

/**
 * Lets the code that OWNS the managed customer groups rename and delete them,
 * while Plugin\Customer\ProtectManagedGroups keeps refusing everybody else.
 *
 * WHY A GUARD AND NOT A DIRECT RESOURCE-MODEL WRITE
 * =================================================
 * Spartrak_B2bPricing has to rename a tier's two groups when the tier is
 * renamed, and delete them when the tier is deleted. The obvious way around
 * the protection plugin is to write through
 * Magento\Customer\Model\ResourceModel\Group instead of the repository — and
 * that quietly skips the group's own events and cache invalidation, which is
 * how a renamed group ends up still showing its old name in a cached admin
 * grid.
 *
 * Suspending the protection for the duration of one deliberate operation
 * keeps every write on the normal repository path. It also keeps the
 * permission explicit and greppable: there is exactly one method in the
 * project that can lift the protection, and every caller of it is visible.
 *
 * The counter, rather than a boolean, is for nesting: provisioning two groups
 * for one tier is two operations inside one outer allow(), and the inner one
 * must not re-arm the protection when it finishes.
 */
class ManagedGroupGuard
{
    private int $depth = 0;

    /**
     * Run $operation with the managed-group protection lifted.
     *
     * The finally is the point of the whole class: an exception inside the
     * operation must never leave the protection off for the rest of the
     * request.
     *
     * @template T
     * @param callable():T $operation
     * @return T
     */
    public function allow(callable $operation): mixed
    {
        $this->depth++;

        try {
            return $operation();
        } finally {
            $this->depth--;
        }
    }

    public function isSuspended(): bool
    {
        return $this->depth > 0;
    }
}
