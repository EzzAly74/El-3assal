<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Group;

/**
 * The answer when tiers are not installed: there is no tier, so there is no
 * tier group.
 *
 * A null object rather than a nullable constructor argument, so GroupResolver
 * never has to ask whether its collaborator exists before using it.
 */
class NoTierGroupResolver implements TierGroupResolverInterface
{
    /**
     * @inheritDoc
     */
    public function resolveGroupId(int $customerId, string $accountType): ?int
    {
        return null;
    }
}
