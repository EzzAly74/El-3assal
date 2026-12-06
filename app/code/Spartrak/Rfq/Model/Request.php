<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model;

use Magento\Framework\Model\AbstractModel;
use Spartrak\Rfq\Model\ResourceModel\Request as RequestResource;

/**
 * One request for quotation (spartrak_rfq_request).
 */
class Request extends AbstractModel
{
    public const OUTCOME_COUPON = 'coupon';
    public const OUTCOME_PRICE_KEPT = 'price_kept';

    /**
     * @var string
     */
    protected $_eventPrefix = 'spartrak_rfq_request';

    protected function _construct(): void
    {
        $this->_init(RequestResource::class);
    }

    public function getCustomerId(): int
    {
        return (int) $this->getData('customer_id');
    }

    public function getStatus(): string
    {
        return (string) $this->getData('status');
    }

    public function getIncrementId(): string
    {
        return (string) $this->getData('increment_id');
    }

    public function isNegotiationUsed(): bool
    {
        return (bool) $this->getData('negotiation_used');
    }

    public function getNegotiationOutcome(): ?string
    {
        $outcome = (string) $this->getData('negotiation_outcome');

        return $outcome !== '' ? $outcome : null;
    }

    public function hasFreeShipping(): bool
    {
        return (bool) $this->getData('free_shipping');
    }

    public function getCouponCode(): ?string
    {
        $code = (string) $this->getData('coupon_code');

        return $code !== '' ? $code : null;
    }

    public function getCouponPercent(): float
    {
        return (float) $this->getData('coupon_percent');
    }

    public function isCouponApplied(): bool
    {
        return (bool) $this->getData('coupon_applied') && $this->getCouponCode() !== null;
    }

    public function getSubtotalOriginal(): float
    {
        return (float) $this->getData('subtotal_original');
    }

    public function getDiscountAmount(): float
    {
        return (float) $this->getData('discount_amount');
    }

    public function getGrandTotal(): float
    {
        return (float) $this->getData('grand_total');
    }

    /** Priced and visible as a quotation (anything after in_review). */
    public function isPriced(): bool
    {
        return $this->getData('priced_at') !== null && $this->getStatus() !== Status::IN_REVIEW;
    }
}
