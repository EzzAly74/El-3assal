<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Customer;

use Magento\Customer\Api\Data\CustomerInterface;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\ApplicationStatus;

/**
 * Reads this module's facts off a CustomerInterface.
 *
 * getCustomAttribute() returns null for a code that does not exist, so a
 * mistyped code reads as "retail customer" instead of failing — which is why
 * the codes come from Attributes and never from a literal, and why every
 * accessor here is the only place that calls getCustomAttribute() at all.
 */
class AccountReader
{
    public function accountType(CustomerInterface $customer): ?string
    {
        $value = $this->value($customer, Attributes::ACCOUNT_TYPE);

        return AccountType::isB2b($value) ? $value : null;
    }

    public function status(CustomerInterface $customer): ?string
    {
        $value = $this->value($customer, Attributes::STATUS);

        return ApplicationStatus::isValid($value) ? $value : null;
    }

    /**
     * Has this customer applied for a business account at all?
     */
    public function isApplicant(CustomerInterface $customer): bool
    {
        return $this->accountType($customer) !== null;
    }

    public function value(CustomerInterface $customer, string $code): ?string
    {
        $attribute = $customer->getCustomAttribute($code);
        if ($attribute === null) {
            return null;
        }

        $value = $attribute->getValue();
        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }
}
