<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\Cart;

use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote\Item\AbstractItem;

/**
 * THE RULE for a cart line that came from an accepted quotation: its quantity
 * is the quoted quantity, and nothing else.
 *
 * WHY
 * ===
 * A quotation prices a QUANTITY. The sales team discounts 100 pistons because
 * the customer is buying 100; the same unit price for 10 is a price nobody
 * agreed to, and for 1,000 it commits stock and margin nobody approved. B2B
 * platforms treat the accepted quote as fixed terms for the same reason:
 * Adobe Commerce B2B edits quantities on the negotiable quote itself
 * (`updateNegotiableQuoteQuantities`, active quotes only) and checks out the
 * agreed lines. Client decision 2026-12-06, replacing Figma C2 — which showed
 * a quoted line raised from 8 to 10 at the quoted price.
 *
 * So, for a quoted line:
 *   - the quantity is fixed: every path that changes it is refused
 *     (Plugin\Quote\KeepQuotedQty);
 *   - removing it is allowed, and removes the quoted price with it;
 *   - a different quantity is a new quotation — the cart says so and links to
 *     the one this line came from;
 *   - the same product bought outside the quote is a separate line at the
 *     shopper's own price (Model\Cart\QuoteToCart's custom option keeps them
 *     apart), so nobody is stopped from buying more.
 *
 * `spartrak_rfq_qty` is set by QuoteToCart once the line exists; a line
 * without it (the moment it is being added, or any ordinary line) is free.
 */
class QuotedLine
{
    public const QTY_FIELD = 'spartrak_rfq_qty';
    public const REQUEST_FIELD = 'spartrak_rfq_request_id';

    /** Quantities are DECIMAL(12,4): anything closer than this is the same. */
    private const EPSILON = 0.00005;

    /**
     * The quantity this line is held to, or null for an ordinary line.
     */
    public function lockedQty(AbstractItem $item): ?float
    {
        $locked = $item->getData(self::QTY_FIELD);

        if ($locked === null || $locked === '' || !is_numeric($locked) || (float) $locked <= 0.0) {
            return null;
        }

        return (float) $locked;
    }

    public function isLocked(AbstractItem $item): bool
    {
        return $this->lockedQty($item) !== null;
    }

    /**
     * @throws LocalizedException when $qty is not the quoted quantity
     */
    public function assertQty(AbstractItem $item, mixed $qty): void
    {
        $locked = $this->lockedQty($item);

        if ($locked === null || !is_numeric($qty) || abs((float) $qty - $locked) < self::EPSILON) {
            return;
        }

        throw new LocalizedException($this->refusal($item, $locked));
    }

    /**
     * @throws LocalizedException for any change other than the quantity alone
     */
    public function assertNotReconfigured(AbstractItem $item): void
    {
        $locked = $this->lockedQty($item);

        if ($locked !== null) {
            throw new LocalizedException($this->refusal($item, $locked));
        }
    }

    private function refusal(AbstractItem $item, float $locked): \Magento\Framework\Phrase
    {
        return __(
            '"%1" is priced for the quoted quantity of %2. To order a different quantity, request a new quotation.',
            (string) $item->getName(),
            rtrim(rtrim(number_format($locked, 4, '.', ''), '0'), '.')
        );
    }
}
