<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Setup\Patch\Data;

use Magento\Framework\Setup\Patch\DataPatchInterface;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\Group\BaseGroups;

/**
 * Creates 'B2B Company' and 'B2B Distributor'.
 *
 * These two are the groups an approved customer sits in before they have a
 * tier, and the groups Spartrak_B2bPricing's index modifier writes the
 * untiered B2B prices into. They exist from install so that approving the very
 * first applicant is a status change and nothing else — not a status change
 * that silently has to create infrastructure first.
 *
 * The work is BaseGroups::idFor()'s, not this patch's: that method already has
 * to create a missing group at runtime (an admin can delete one from the
 * Customer Groups screen), so having the patch duplicate the creation would be
 * two implementations of "what does a base B2B group look like" — and the one
 * that runs rarely is the one that would drift.
 */
class CreateBaseB2bGroups implements DataPatchInterface
{
    public function __construct(
        private readonly BaseGroups $baseGroups
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function getDependencies(): array
    {
        return [AddB2bCustomerAttributes::class];
    }

    /**
     * @inheritDoc
     */
    public function getAliases(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public function apply(): self
    {
        foreach (AccountType::all() as $accountType) {
            $this->baseGroups->idFor($accountType);
        }

        return $this;
    }
}
