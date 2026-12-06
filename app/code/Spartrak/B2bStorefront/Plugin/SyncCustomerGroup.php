<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Plugin;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Model\Customer\NotificationStorage;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\ActionInterface;
use Psr\Log\LoggerInterface;
use Spartrak\B2bStorefront\Model\GroupChangeSync;

/**
 * Moves a signed-in shopper's session to the customer group their record now
 * has, on the FIRST storefront request after the change — GET included.
 *
 * WHY THIS EXISTS
 * ===============
 * Approving an application (B2B › Applications), assigning a tier, or the
 * nightly tier recalculation changes `customer_entity.group_id` from the
 * admin or from cron. The customer's session still carries the old group, and
 * the session group is what prices every page: the HTTP context the full-page
 * cache varies on, Spartrak_B2bPricing's projection, and the cart.
 *
 * Magento flags such a save (Customer resource `_afterSave()` →
 * NotificationStorage::UPDATE_CUSTOMER_SESSION), but its own consumer,
 * Magento\Customer\Model\Plugin\CustomerNotification, refreshes the session on
 * POST requests only (2.4.8). An approved distributor browsing the catalogue
 * therefore kept seeing retail prices until their first add-to-cart — the
 * reported "accepted as distributor, still sees 500".
 *
 * WHAT IT DOES, AND WHAT IT LEAVES TO CORE
 * ========================================
 * Only the customer group is synced (and the cart re-priced, through the same
 * GroupChangeSync the cancel flow uses). The notification is NOT consumed:
 * core's POST-time refresh — session id regeneration and the full customer
 * data reload — still runs exactly as before.
 *
 * ORDER
 * =====
 * sortOrder 5, before Magento_Customer's ContextPlugin (10), so the HTTP
 * context — and therefore the X-Magento-Vary cookie set on this response —
 * already carries the new group. A full-page-cache hit never reaches a
 * controller, but every page fires the private-content `customer/section/load`
 * request, which does; that response corrects the vary cookie, so at worst one
 * cached page view is served under the old group.
 *
 * COST
 * ====
 * Guests: nothing. Signed-in shoppers: one cache `test()` per request. The
 * customer is loaded only while a notification is pending, which is the short
 * window between an admin/cron save and the shopper's next POST.
 */
class SyncCustomerGroup
{
    public function __construct(
        private readonly CustomerSession $customerSession,
        private readonly NotificationStorage $notificationStorage,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly GroupChangeSync $groupChangeSync,
        private readonly LoggerInterface $logger
    ) {
    }

    public function beforeExecute(ActionInterface $subject): void
    {
        $customerId = (int) $this->customerSession->getCustomerId();

        if ($customerId <= 0
            || !$this->notificationStorage->isExists(NotificationStorage::UPDATE_CUSTOMER_SESSION, $customerId)
        ) {
            return;
        }

        try {
            $customer = $this->customerRepository->getById($customerId);
        } catch (\Exception $e) {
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
    }
}
