<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Plugin\Checkout;

use Magento\Checkout\CustomerData\AbstractItem;
use Magento\Quote\Model\Quote\Item;
use Spartrak\Rfq\Model\Cart\QuotedLine;

/**
 * Tells the mini cart which of its lines are quoted, so it shows their
 * quantity as fixed instead of offering a dropdown the server would refuse
 * (Model\Cart\QuotedLine). Adds `spartrak_rfq_qty` to the line's customer
 * data: the quoted quantity, or null for an ordinary line.
 */
class QuotedMinicartLine
{
    public function __construct(
        private readonly QuotedLine $quotedLine
    ) {
    }

    /**
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    public function afterGetItemData(AbstractItem $subject, array $result, Item $item): array
    {
        $result[QuotedLine::QTY_FIELD] = $this->quotedLine->lockedQty($item);

        return $result;
    }
}
