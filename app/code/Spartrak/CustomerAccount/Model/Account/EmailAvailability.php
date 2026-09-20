<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAccount\Model\Account;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * "Does this email address already belong to somebody else?" — asked in one
 * place, by everything that needs to know.
 *
 * ===========================================================================
 * TWO CALLERS, AND THEY MUST NOT BE ABLE TO DISAGREE
 * ===========================================================================
 * Controller\Account\CheckEmail asks it while the shopper is still typing, so
 * the card can mark the field before anything is submitted.
 * Plugin\Customer\RejectTakenEmail asks it on the submit itself, because a live
 * check can be raced, scripted around, or simply not run.
 *
 * A live validation that says one thing and a submit that says another is worse
 * than no live validation, so there is one implementation and both hold it.
 *
 * ===========================================================================
 * THE TEST MATCHES THE ONE CORE ENFORCES AT THE SAVE
 * ===========================================================================
 * Magento\Customer\Model\ResourceModel\Customer::_beforeSave() refuses when a
 * row exists with the same email, in the same website IF AND ONLY IF account
 * sharing is website-scoped, and with a different entity_id. All three clauses
 * are reproduced here:
 *
 *   email + website   CustomerRepositoryInterface::get($email, $websiteId)
 *                     resolves through CustomerRegistry::retrieveByEmail() to
 *                     that same ResourceModel\Customer::loadByEmail(), which
 *                     applies the website clause off the same
 *                     getSharingConfig()->isWebsiteScope(). Global sharing
 *                     therefore widens BOTH tests together and they cannot
 *                     drift apart.
 *
 *   different row     the found id is compared with the signed-in one, so
 *                     re-submitting your own address is not a clash.
 *
 * ===========================================================================
 * WHY NOT AccountManagementInterface::isEmailAvailable()
 * ===========================================================================
 * IT LOOKS LIKE EXACTLY THIS METHOD AND IS NOT. Its first four lines are:
 *
 *     $guestLoginConfig = $this->scopeConfig->getValue(
 *         self::GUEST_CHECKOUT_LOGIN_OPTION_SYS_CONFIG, ...);
 *     if (!$guestLoginConfig) {
 *         return true;
 *     }
 *
 * — `checkout/options/enable_guest_checkout_login`, core's anti-enumeration
 * guard for the ANONYMOUS webapi endpoint of the same name, shipped off and off
 * on this store. So it answers "available" for every address ever passed to it.
 * It fails OPEN, silently, and an earlier fix for the reported defect was built
 * on it and therefore did nothing at all.
 *
 * Turning that setting on is not the alternative: its own admin comment says it
 * would "allow unauthenticated users to query if an e-mail address is already
 * associated with a customer account ... at the cost of exposing information to
 * unauthenticated users". This asks the repository directly instead, which is
 * what that method itself does once past the guard.
 *
 * ===========================================================================
 * EVERY UNCERTAINTY ANSWERS "NOT TAKEN"
 * ===========================================================================
 * A lookup that cannot be performed must not refuse a legitimate change. Core
 * still applies the same rule at the save, so the cost of a false "free" is a
 * worse error message; the cost of a false "taken" is a customer locked out of
 * editing their own account.
 */
class EmailAvailability
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customerRepository
    ) {
    }

    /**
     * Is $email registered to an account other than $customerId's?
     *
     * @param string $email as typed, untrimmed
     * @param int $customerId the signed-in customer this is being asked for
     */
    public function isTakenByAnother(string $email, int $customerId): bool
    {
        $email = trim($email);

        if ($email === '' || $customerId <= 0) {
            return false;
        }

        try {
            $customer = $this->customerRepository->getById($customerId);
        } catch (NoSuchEntityException | LocalizedException) {
            return false;
        }

        // Re-submitting your own address is not a clash. Compared
        // case-insensitively because that is how the unique index behaves — the
        // column is a case-insensitive collation — so `A@b.com` and `a@b.com`
        // are the same account to Magento and must be to this.
        if (strcasecmp($email, (string) $customer->getEmail()) === 0) {
            return false;
        }

        try {
            $owner = $this->customerRepository->get($email, (int) $customer->getWebsiteId());
        } catch (NoSuchEntityException) {
            // Nobody owns it. The ordinary success path.
            return false;
        } catch (LocalizedException) {
            // The question could not be asked. See the class header.
            return false;
        }

        // The `entity_id != :entity_id` clause of core's own check. Reachable
        // when account sharing is GLOBAL and the lookup ignored the website, so
        // the row it found can legitimately be this customer.
        return (int) $owner->getId() !== $customerId;
    }

    /**
     * The one wording for this failure, so the field error the live check
     * renders and the one the submit renders are the same sentence.
     */
    public function getTakenMessage(): \Magento\Framework\Phrase
    {
        return __('This email address is already used by another account. Please enter a different one.');
    }
}
