<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Plugin;

use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address\FreeShippingInterface;
use Spartrak\Rfq\Model\ResourceModel\Request as RequestResource;

/**
 * «الشحن مجاني» on a quotation (Figma B3) keeps the cart's shipping free once
 * it is accepted, also with the customer's own products beside the quoted
 * ones (C2 still reads «0 ج.م (مجانا)»).
 *
 * Only adds a yes: a cart that is already free (a cart rule) stays free, and
 * a cart without a line from a free-shipping quotation is left alone. The
 * address's flag then reaches the carrier's rate request, which prices every
 * tier at 0 (Spartrak_Shipping's carrier).
 */
class FreeShipping
{
    public function __construct(
        private readonly RequestResource $requestResource
    ) {
    }

    /**
     * @param FreeShippingInterface $subject
     * @param bool $result
     * @param Quote $quote
     * @param array<int, mixed> $items
     */
    public function afterIsFreeShipping(FreeShippingInterface $subject, $result, Quote $quote, $items): bool
    {
        if ($result) {
            return true;
        }

        $requestIds = [];

        foreach ((array) $items as $item) {
            $requestId = $item instanceof Quote\Item\AbstractItem
                ? (int) $item->getData('spartrak_rfq_request_id')
                : 0;

            if ($requestId > 0) {
                $requestIds[$requestId] = $requestId;
            }
        }

        return $this->requestResource->anyFreeShipping(array_values($requestIds));
    }
}
