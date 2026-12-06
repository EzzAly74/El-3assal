<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Spartrak\B2b\Model\ApplicationStatus;
use Spartrak\B2b\Model\Customer\AccountReader;

/**
 * Who may use quotations: a signed-in customer whose business account is
 * APPROVED (Figma shows «طلب عرض سعر» and «عروض الأسعار» on the approved
 * account only). The answer comes from Spartrak_B2b; this only asks.
 */
class Access
{
    private ?CustomerInterface $customer = null;

    private bool $resolved = false;

    public function __construct(
        private readonly CustomerSession $customerSession,
        private readonly AccountReader $accountReader,
        private readonly Config $config
    ) {
    }

    /**
     * The signed-in approved business customer, or null.
     */
    public function businessCustomer(): ?CustomerInterface
    {
        if ($this->resolved) {
            return $this->customer;
        }

        $this->resolved = true;

        if (!$this->customerSession->isLoggedIn()) {
            return null;
        }

        $customer = $this->customerSession->getCustomerData();

        if ($customer === null
            || !$this->config->isEnabled((int) $customer->getStoreId())
            || !$this->accountReader->isApplicant($customer)
            || $this->accountReader->status($customer) !== ApplicationStatus::APPROVED
        ) {
            return null;
        }

        return $this->customer = $customer;
    }

    public function isAllowed(): bool
    {
        return $this->businessCustomer() !== null;
    }
}
