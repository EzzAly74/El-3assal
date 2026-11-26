<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Checkout\ViewModel;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Does the signed-in customer still have to add a phone before checking out?
 *
 * On this store the phone is the account's identity: pickup orders are
 * released against it and phone sign-in uses it. A Google sign-up
 * (Spartrak_SocialLogin) has none. Read on the checkout page, which core
 * already renders uncached (checkout.root is cacheable="false"), so this
 * per-customer answer is never served to anyone else.
 */
class PhoneRequirement implements ArgumentInterface
{
    /** Spartrak_CustomerAuth's verified phone (its AddPhoneAttributes patch). */
    private const CUSTOMER_PHONE_ATTRIBUTE = 'phone_number';

    public function __construct(
        private readonly CustomerSession $customerSession
    ) {
    }

    public function isRequired(): bool
    {
        if (!$this->customerSession->isLoggedIn()) {
            return false;
        }

        $phone = $this->customerSession->getCustomerData()->getCustomAttribute(self::CUSTOMER_PHONE_ATTRIBUTE);

        return $phone === null || trim((string) $phone->getValue()) === '';
    }
}
