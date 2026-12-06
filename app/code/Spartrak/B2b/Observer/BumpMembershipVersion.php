<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Observer;

use Magento\Customer\Model\Customer;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Spartrak\B2b\Model\Group\MembershipChange;

/**
 * customer_save_after: a saved customer whose group changed renews the
 * membership token once the save commits (Model\Group\MembershipChange), so
 * their open browser session picks up the new group on its next page view.
 *
 * Every save path reaches here — the approval (Model\Application\Reviewer),
 * the admin customer form, DeriveCustomerGroup's own correction — because
 * CustomerRepository::save() loads the previous record into the model's
 * original data before saving. Set-based moves that bypass the model
 * (Spartrak_B2bPricing's GroupMover) renew the token themselves.
 *
 * A NEW account has no original group and is skipped: nobody can be browsing
 * under a group it never had, and renewing the token on every registration
 * would cost every signed-in shopper a fresh page for nothing.
 */
class BumpMembershipVersion implements ObserverInterface
{
    public function __construct(
        private readonly MembershipChange $membershipChange
    ) {
    }

    public function execute(Observer $observer): void
    {
        $customer = $observer->getEvent()->getDataObject();

        if (!$customer instanceof Customer) {
            return;
        }

        $before = $customer->getOrigData('group_id');

        if ($before === null || $before === '' || (int) $before === (int) $customer->getGroupId()) {
            return;
        }

        $this->membershipChange->record();
    }
}
