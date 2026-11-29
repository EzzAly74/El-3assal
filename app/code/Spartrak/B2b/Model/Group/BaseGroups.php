<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Group;

use Magento\Framework\Exception\LocalizedException;

/**
 * Finds — and, if someone has removed them, restores — the two base B2B
 * customer groups.
 *
 * Setup\Patch\Data\CreateBaseB2bGroups creates them at install time. This
 * class exists for the rest of the time: it answers "which group id is
 * 'B2B Distributor'?" on every group derivation and every tier deletion, so
 * the answer is resolved once per request and then held.
 *
 * The creating and finding themselves belong to ManagedGroups, which does the
 * same job for every tier's pair of groups. Duplicating the tax-class rule
 * here would mean two definitions of what a B2B group looks like, and the one
 * that runs rarely is the one that would drift.
 */
class BaseGroups
{
    /** @var array<string, int> code => group id, for the life of the request */
    private array $resolved = [];

    public function __construct(
        private readonly ManagedGroups $managedGroups
    ) {
    }

    /**
     * The group id an approved customer of this type belongs to when they
     * have no tier.
     *
     * @throws LocalizedException
     */
    public function idFor(string $accountType): int
    {
        $code = GroupCode::base($accountType);

        if (!isset($this->resolved[$code])) {
            $this->resolved[$code] = $this->managedGroups->findByCode($code)
                ?? $this->managedGroups->create($code);
        }

        return $this->resolved[$code];
    }
}
