<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\SocialLogin\Model;

use Magento\Customer\Api\AccountManagementInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Api\Data\CustomerInterfaceFactory;
use Magento\Customer\Model\AuthenticationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Exception\State\UserLockedException;
use Magento\Store\Model\StoreManagerInterface;
use Spartrak\SocialLogin\Model\Google\Identity;
use Spartrak\SocialLogin\Model\ResourceModel\SocialLink;

/**
 * Which customer a Google identity signs in as — creating one if needed.
 *
 * In order:
 *   1. An identity linked before signs in as that customer, even if the email
 *      on either side has changed since: the link is keyed by Google's
 *      permanent subject id.
 *   2. Otherwise, a customer of this website with the SAME, Google-VERIFIED
 *      email is linked and signed in. An unverified email is never trusted to
 *      claim an existing account.
 *   3. Otherwise a new customer is created through Magento's own
 *      AccountManagement (validation, welcome email, events), with no
 *      password — they sign in with Google, or set one with "forgot password".
 *      Their email is already verified by Google, so a store that requires
 *      email confirmation has it confirmed with the key Magento issued.
 *
 * Phone numbers stay what CustomerAuth makes them: verified by OTP. A Google
 * account carries no phone, so none is set here.
 */
class AccountResolver
{
    public const PROVIDER_GOOGLE = 'google';

    public function __construct(
        private readonly SocialLink $links,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly CustomerInterfaceFactory $customerFactory,
        private readonly AccountManagementInterface $accountManagement,
        private readonly AuthenticationInterface $authentication,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @throws LocalizedException
     */
    public function resolveGoogle(Identity $identity): CustomerInterface
    {
        $store = $this->storeManager->getStore();
        $websiteId = (int) $store->getWebsiteId();
        $linkedId = $this->links->findCustomerId(self::PROVIDER_GOOGLE, $identity->subject);

        if ($linkedId !== null) {
            return $this->assertUsable($this->customerRepository->getById($linkedId));
        }

        if ($identity->email === '' || !$identity->emailVerified) {
            throw new LocalizedException(
                __('Your Google account has no verified email address, so it cannot be used to sign in here.')
            );
        }

        try {
            $customer = $this->assertUsable($this->customerRepository->get($identity->email, $websiteId));
        } catch (NoSuchEntityException) {
            $customer = $this->create($identity, (int) $store->getId(), $websiteId);
        }

        $this->links->link((int) $customer->getId(), self::PROVIDER_GOOGLE, $identity->subject, $identity->email);

        return $customer;
    }

    private function create(Identity $identity, int $storeId, int $websiteId): CustomerInterface
    {
        [$firstName, $lastName] = $this->names($identity);

        $customer = $this->customerFactory->create();
        $customer->setEmail($identity->email);
        $customer->setFirstname($firstName);
        $customer->setLastname($lastName);
        $customer->setStoreId($storeId);
        $customer->setWebsiteId($websiteId);

        $created = $this->accountManagement->createAccount($customer);

        // Google has verified the address; asking the shopper to confirm it
        // again by email would only block them.
        $confirmation = (string) $created->getConfirmation();

        if ($confirmation !== '') {
            $created = $this->accountManagement->activateById((int) $created->getId(), $confirmation);
        }

        return $created;
    }

    /**
     * Magento requires both names. Google's given/family names are used as
     * given; a one-word Google name (common for Arabic display names) fills
     * both, rather than inventing a surname.
     *
     * @return array{0: string, 1: string}
     */
    private function names(Identity $identity): array
    {
        $first = $identity->givenName;
        $last = $identity->familyName;

        if ($first === '' && $identity->name !== '') {
            $parts = preg_split('/\s+/u', $identity->name, 2) ?: [];
            $first = $parts[0] ?? '';
            $last = $last !== '' ? $last : ($parts[1] ?? '');
        }

        if ($first === '') {
            $first = strstr($identity->email, '@', true) ?: $identity->email;
        }

        return [$first, $last !== '' ? $last : $first];
    }

    /**
     * @throws UserLockedException
     */
    private function assertUsable(CustomerInterface $customer): CustomerInterface
    {
        if ($this->authentication->isLocked((int) $customer->getId())) {
            throw new UserLockedException(__('The account is locked.'));
        }

        return $customer;
    }
}
