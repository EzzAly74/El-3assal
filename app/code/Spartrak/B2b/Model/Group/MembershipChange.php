<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Group;

use Magento\Customer\Model\ResourceModel\Customer as CustomerResource;

/**
 * "A customer's group has just changed": renews the membership token
 * (MembershipVersion), but only once the change is COMMITTED.
 *
 * WHY AFTER COMMIT
 * ================
 * Renewing inside the transaction opens a race that strands a shopper: a page
 * view arriving in between sees the new token, re-reads the customer, still
 * gets the OLD group (not committed yet), and is handed the new token — so it
 * is never refreshed again. Magento's own commit callbacks
 * (AbstractDb::addCommitCallback, the mechanism its indexers use to reindex
 * a saved entity) run when the outermost transaction on the connection
 * commits, whichever resource model opened it — a customer save, a tier save
 * moving a tier's members, or no transaction at all, in which case the token
 * is renewed straight away.
 *
 * Several changes in one transaction renew the token once.
 */
class MembershipChange
{
    private bool $pending = false;

    public function __construct(
        private readonly CustomerResource $customerResource,
        private readonly MembershipVersion $membershipVersion
    ) {
    }

    public function record(): void
    {
        if ($this->customerResource->getConnection()->getTransactionLevel() === 0) {
            $this->membershipVersion->bump();

            return;
        }

        if ($this->pending) {
            return;
        }

        $this->pending = true;
        $this->customerResource->addCommitCallback(function (): void {
            $this->pending = false;
            $this->membershipVersion->bump();
        });
    }
}
