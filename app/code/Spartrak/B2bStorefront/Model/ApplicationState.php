<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Model;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\Customer\AccountReader;
use Spartrak\B2b\Model\Group\GroupCode;
use Spartrak\B2b\Model\Group\ManagedGroups;

/**
 * "Has the signed-in shopper submitted a business application?" — answered
 * from the customer session, so the header can ask it on every request
 * without a database read.
 *
 * ===========================================================================
 * WHAT IT DRIVES
 * ===========================================================================
 * Figma shows the header's "انضم كموزع أو كشركة" button to retail shoppers and
 * hides it once an application is in (pending, approved, rejected — the
 * "Deltas between audience states" table in .claude/b2b-figma/02) or the
 * shopper is in a business group at all (hasJoined()). A draft still sees
 * it: the button is how they get back to the wizard.
 *
 * ===========================================================================
 * WHY THE SESSION, AND WHY IT CANNOT GO STALE IN A WAY THAT MATTERS
 * ===========================================================================
 * The value is computed once per session (one customer load) and cached in
 * it. It changes only through:
 *   - the shopper's own submit, which calls remember() in their session;
 *   - an admin decision, which only ever moves pending → approved/rejected,
 *     i.e. from "submitted" to "submitted" — the flag is unaffected.
 * So no transition made by someone else can make the cached value wrong.
 */
class ApplicationState
{
    private const SESSION_KEY = 'spartrak_b2b_application_submitted';

    private const CANCELLED_KEY = 'spartrak_b2b_account_cancelled';

    /** "{group id}:{0|1}" — the answer of isBusinessMember() and the group it was for. */
    private const MEMBER_KEY = 'spartrak_b2b_business_member';

    public function __construct(
        private readonly CustomerSession $customerSession,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AccountReader $accountReader,
        private readonly ManagedGroups $managedGroups,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Does the header's Join button still apply to this shopper? No once they
     * have applied (isSubmitted()) — and no for anyone who already shops as a
     * business, application or not: Figma has the button "absent" for every
     * approved state, and an admin can put a customer straight into a business
     * group (or a tier) without the wizard ever running.
     */
    public function hasJoined(): bool
    {
        return $this->isSubmitted() || $this->isBusinessMember();
    }

    /**
     * Is the session's customer group one of the B2B groups — a base group
     * or any tier's (GroupCode::isManaged)?
     *
     * Read from the session's group, which Plugin\SyncCustomerGroup keeps in
     * step with the customer record, and cached in the session WITH that
     * group id: a group change is a new id, so it is re-answered on the very
     * request that applies it, and every other request costs no query.
     */
    public function isBusinessMember(): bool
    {
        if (!$this->customerSession->isLoggedIn()) {
            return false;
        }

        $groupId = (int) $this->customerSession->getCustomerGroupId();
        $cached = (string) $this->customerSession->getData(self::MEMBER_KEY);

        if ($cached !== '' && str_starts_with($cached, $groupId . ':')) {
            return str_ends_with($cached, ':1');
        }

        $code = $this->managedGroups->codeOf($groupId);
        $member = $code !== null && GroupCode::isManaged($code);
        $this->customerSession->setData(self::MEMBER_KEY, $groupId . ':' . ($member ? 1 : 0));

        return $member;
    }

    /**
     * False for guests without touching the session store.
     */
    public function isSubmitted(): bool
    {
        if (!$this->customerSession->isLoggedIn()) {
            return false;
        }

        $cached = $this->customerSession->getData(self::SESSION_KEY);

        if ($cached !== null) {
            return (bool) $cached;
        }

        try {
            $customer = $this->customerRepository->getById((int) $this->customerSession->getCustomerId());
            $submitted = $this->accountReader->isSubmitted($customer);
        } catch (\Exception $e) {
            // Unknown is treated as "not submitted": the worst case is a
            // visible Join button that leads to the wizard, which then sends
            // a submitted applicant to their account. Never an error page.
            $this->logger->warning('Spartrak_B2bStorefront: application state unavailable', ['exception' => $e]);

            return false;
        }

        $this->customerSession->setData(self::SESSION_KEY, $submitted ? 1 : 0);

        return $submitted;
    }

    /**
     * Record the state of a customer the caller already holds — on login,
     * and after the shopper's own submit — saving the lookup.
     */
    public function remember(CustomerInterface $customer): void
    {
        $this->customerSession->setData(self::SESSION_KEY, $this->accountReader->isSubmitted($customer) ? 1 : 0);
    }

    public function forget(): void
    {
        $this->customerSession->unsetData(self::SESSION_KEY);
    }

    /**
     * The business account was just cancelled: the next business-account page
     * opens with the "اتلغى حساب الأعمال" dialog (Figma 1605:111295) over the
     * not-joined state. One render only, so a reload does not reopen it.
     */
    public function markCancelled(): void
    {
        $this->customerSession->setData(self::CANCELLED_KEY, 1);
    }

    public function consumeCancelled(): bool
    {
        $cancelled = (bool) $this->customerSession->getData(self::CANCELLED_KEY);

        if ($cancelled) {
            $this->customerSession->unsetData(self::CANCELLED_KEY);
        }

        return $cancelled;
    }
}
