<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Plugin;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Spartrak\B2bStorefront\Model\GroupChangeSync;
use Spartrak\B2bStorefront\Model\MembershipCookie;

/**
 * Moves a signed-in shopper's session to the customer group their record now
 * has, on the first storefront request after the change — a page view, not
 * a sign-in.
 *
 * WHY THIS EXISTS
 * ===============
 * Approving an application, assigning a tier, the tier recalculation or an
 * admin edit changes `customer_entity.group_id`. The session still carries
 * the old group, and the session group prices every page: the HTTP context
 * the full-page cache varies on, Spartrak_B2bPricing's projection, the cart.
 * Magento itself re-reads it at sign-in, and on POST requests after a
 * customer save (Plugin\CustomerNotification) — so an approved distributor
 * kept seeing retail prices until they signed out and in again.
 *
 * WHEN IT LOOKS
 * =============
 * Only when the browser's membership token is out of date
 * (Model\MembershipCookie): Spartrak_B2b renews that token after ANY group
 * change, including the set-based moves of Spartrak_B2bPricing's GroupMover,
 * which bypass the customer save and so never raise Magento's own session
 * notification. One customer read per browser per change; nothing at all on
 * the requests in between. A stale browser is also refused the full-page
 * cache (Plugin\PageCache\RenderStaleMembership), so this plugin is
 * guaranteed to run for it.
 *
 * sortOrder 5 (etc/frontend/di.xml) runs it before Magento_Customer's
 * ContextPlugin (10), so the HTTP context — the page-cache key of this very
 * response, and its vary cookie — already carries the new group.
 */
class SyncCustomerGroup
{
    public function __construct(
        private readonly CustomerSession $customerSession,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly GroupChangeSync $groupChangeSync,
        private readonly MembershipCookie $membershipCookie,
        private readonly LoggerInterface $logger
    ) {
    }

    public function beforeExecute(ActionInterface $subject): void
    {
        $customerId = (int) $this->customerSession->getCustomerId();

        if ($customerId <= 0 || $this->membershipCookie->isCurrent()) {
            return;
        }

        try {
            $customer = $this->customerRepository->getById($customerId);
        } catch (LocalizedException $e) {
            // A customer record that cannot be read is a deleted or broken
            // account, not a group change: the page renders at the session's
            // group, as it would have without this plugin.
            $this->logger->warning(
                'Spartrak_B2bStorefront: could not read customer ' . $customerId . ' to sync the session group',
                ['exception' => $e]
            );

            return;
        }

        if ((int) $customer->getGroupId() === (int) $this->customerSession->getCustomerGroupId()) {
            return;
        }

        $this->customerSession->setCustomerData($customer);
        $this->groupChangeSync->apply($customer);
        $this->membershipCookie->markGroupChanged();
    }
}
