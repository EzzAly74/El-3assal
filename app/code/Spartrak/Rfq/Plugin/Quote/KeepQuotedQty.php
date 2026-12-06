<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Plugin\Quote;

use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use Spartrak\Rfq\Model\Cart\QuotedLine;

/**
 * Holds a quoted cart line to its quoted quantity (Model\Cart\QuotedLine),
 * whichever way the change arrives.
 *
 * WHY ON THE QUOTE ITEM AND NOT ON THE CART CONTROLLERS
 * =====================================================
 * A cart quantity changes through the cart page (Checkout\Model\Cart::
 * updateItems), its pre-submit check (checkout/cart/updateItemQty), the mini
 * cart (Checkout\Model\Sidebar), REST (CartItemPersister), GraphQL
 * (UpdateCartItem) and the admin's order screen. Every one of them ends in
 * Quote\Item::setQty() — so guarding that one method guards all of them, and
 * any path added later, where guarding the controllers would leave the APIs
 * open. Each of those callers already turns a LocalizedException into the
 * message the shopper sees.
 *
 * Magento itself calls setQty() with the line's CURRENT quantity (AbstractItem::
 * checkData() on every totals run), which the rule accepts.
 *
 * Reconfiguring a line (Quote::updateItem(): the cart's edit link, REST or
 * GraphQL with options) rebuilds it from a new buy request, which would drop
 * the quotation link and the quoted price along with the quantity — so a
 * quoted line cannot be reconfigured at all.
 */
class KeepQuotedQty
{
    public function __construct(
        private readonly QuotedLine $quotedLine
    ) {
    }

    /**
     * @throws LocalizedException
     */
    public function beforeSetQty(Item $subject, mixed $qty): void
    {
        $this->quotedLine->assertQty($subject, $qty);
    }

    /**
     * @param int|string $itemId
     * @param DataObject|array<string, mixed>|false|null $buyRequest
     * @param DataObject|array<string, mixed>|null $params
     * @throws LocalizedException
     */
    public function beforeUpdateItem(Quote $subject, mixed $itemId, mixed $buyRequest = false, mixed $params = null): void
    {
        $item = $subject->getItemById($itemId);

        if ($item instanceof Item) {
            $this->quotedLine->assertNotReconfigured($item);
        }
    }
}
