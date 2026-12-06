<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Model;

use Magento\Customer\Api\AccountManagementInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Validator\EmailAddress as EmailValidator;
use Spartrak\B2b\Exception\ApplicationValidationException;
use Spartrak\B2b\Model\Application\DetailsValidator;
use Spartrak\CustomerAuth\Model\Customer\PlaceholderEmail;

/**
 * Gives a phone-created business account the email its owner typed into the
 * application, instead of the synthesized `phone-…@phone.sparetrak.invalid`.
 *
 * WHY
 * ===
 * The wizard creates the account at Step 2 with phone + password (OTP is the
 * only way to create an account, Spartrak_CustomerAuth), and Registrar gives
 * it a placeholder address because no email has been asked for yet. Step 3
 * then asks for the business email — so the shopper HAS given an email, and
 * the account kept showing the placeholder in the admin, on orders and in
 * every Magento email that reads `customer_entity.email`.
 *
 * WHAT IT CHANGES, AND WHAT IT NEVER DOES
 * =======================================
 * Only a placeholder is replaced. An account that already has a real email
 * (a shopper who signed up some other way and applies from their account)
 * keeps it: the business email is a contact address for the application, and
 * silently changing somebody's sign-in email would be the wrong surprise.
 *
 * The address is set on the customer object BEFORE Draft saves it, so it goes
 * in the same repository save as the application details — one write, and
 * Magento's own unique-email-per-website rule still applies underneath.
 *
 * An address that already belongs to another account is refused on the email
 * field rather than ignored: two accounts cannot share an email, and keeping
 * the placeholder without saying so is how this bug looked in the first place.
 */
class AccountEmail
{
    public function __construct(
        private readonly PlaceholderEmail $placeholderEmail,
        private readonly AccountManagementInterface $accountManagement,
        private readonly EmailValidator $emailValidator
    ) {
    }

    /**
     * @throws ApplicationValidationException when the address belongs to another account
     */
    public function adopt(CustomerInterface $customer, string $businessEmail): void
    {
        $email = strtolower(trim($businessEmail));
        $storeId = $customer->getStoreId() === null ? null : (int) $customer->getStoreId();

        if (!$this->placeholderEmail->isPlaceholder($customer->getEmail(), $storeId)
            || $email === ''
            // Malformed input is DetailsValidator's to report, with its own copy.
            || !$this->emailValidator->isValid($email)
        ) {
            return;
        }

        $websiteId = $customer->getWebsiteId() === null ? null : (int) $customer->getWebsiteId();

        if (!$this->accountManagement->isEmailAvailable($email, $websiteId)) {
            throw new ApplicationValidationException([
                DetailsValidator::BUSINESS_EMAIL => __(
                    'This email already belongs to another account. Use a different email, or sign in to that account and apply from there.'
                ),
            ]);
        }

        $customer->setEmail($email);
    }
}
