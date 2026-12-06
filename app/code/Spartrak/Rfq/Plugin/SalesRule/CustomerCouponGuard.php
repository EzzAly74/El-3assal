<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Plugin\SalesRule;

use Magento\Quote\Model\Quote\Address;
use Magento\SalesRule\Model\Rule;
use Magento\SalesRule\Model\Utility;
use Spartrak\Rfq\Model\ResourceModel\Request as RequestResource;

/**
 * The negotiation coupon is «لحسابك بس» (Figma D4): a cart rule the sales
 * team issued for one quotation applies only to that quotation's customer.
 * A code passed on to somebody else is refused like an invalid one.
 *
 * Magento has no "this customer only" condition. The rule's customer groups
 * are every group (so a tier change does not break it); this is the actual
 * restriction.
 *
 * Only specific-coupon rules are looked up: an automatic rule is never a
 * quotation's, so the common case costs nothing, and a specific-coupon rule
 * is only processed when its code is on the cart.
 */
class CustomerCouponGuard
{
    /** @var array<int, int|null> rule id => owning customer id */
    private array $owners = [];

    public function __construct(
        private readonly RequestResource $requestResource
    ) {
    }

    /**
     * @param Utility $subject
     * @param bool $result
     * @param Rule $rule
     * @param Address $address
     */
    public function afterCanProcessRule(Utility $subject, $result, $rule, $address): bool
    {
        if (!$result
            || !$rule instanceof Rule
            || (int) $rule->getCouponType() !== Rule::COUPON_TYPE_SPECIFIC
            || (bool) $rule->getUseAutoGeneration()
        ) {
            return (bool) $result;
        }

        $ruleId = (int) $rule->getId();

        if (!array_key_exists($ruleId, $this->owners)) {
            $this->owners[$ruleId] = $this->requestResource->customerForCouponRule($ruleId);
        }

        $owner = $this->owners[$ruleId];

        if ($owner === null) {
            return true;
        }

        $quote = $address instanceof Address ? $address->getQuote() : null;

        return $quote !== null && (int) $quote->getCustomerId() === $owner;
    }
}
