<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Checkout\Block\Adminhtml\Order\View;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Registry;
use Magento\Sales\Model\Order;

/**
 * The shopper's own note about their order, on the admin order view.
 *
 * ===========================================================================
 * THE REPORTED DEFECT
 * ===========================================================================
 * "comment on order does not appear anywhere and it should appear for admin."
 *
 * Accurate, and the note was never lost — only never drawn. Controller\Note
 * \Save writes it to `quote.customer_note`, Magento_Sales' own fieldset.xml
 * copies `customer_note` onto the order through the `sales_convert_quote`
 * fieldset, so `sales_order.customer_note` has held the text all along.
 *
 * That controller's docblock says "the admin order view already displays it."
 * It does not. Checked across Magento 2.4.8: `customer_note` appears in
 * module-sales' adminhtml views exactly twice, both in ORDER CREATE
 * (Block\Adminhtml\Order\Create\Comment and its template) — the field an
 * admin types into when raising an order by hand. Nothing on the order VIEW
 * screen, and nothing in the order grid, ever reads it back. So a shopper's
 * delivery instruction was written to the database and then shown to nobody.
 *
 * ===========================================================================
 * WHY A ROW IN "ORDER & ACCOUNT INFORMATION" AND NOT A NEW SECTION
 * ===========================================================================
 * `Magento_Sales::order/view/info.phtml` calls `$block->getChildHtml()` inside
 * the `admin__table-secondary` table that lists Order Date, Order Status and
 * Purchased From — an extension point core provides precisely so a module can
 * add an order-level fact without touching the template. The note is exactly
 * that kind of fact, and it belongs beside the status rather than below the
 * totals: it is the first thing a picker needs to read, and a section further
 * down the page is a section that gets scrolled past.
 *
 * It therefore needs no template override and no layout surgery — one child
 * block emitting one `<tr>`.
 *
 * ===========================================================================
 * IT DRAWS NOTHING WHEN THERE IS NO NOTE
 * ===========================================================================
 * Most orders have none, and an empty "Customer comment —" row on every order
 * is noise that trains staff to ignore the row on the orders that do have one.
 * `_toHtml()` short-circuits, so the block costs a null check on those orders
 * and emits no markup at all.
 */
class CustomerNote extends Template
{
    public function __construct(
        Context $context,
        private readonly Registry $registry,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * The order this screen is showing.
     *
     * From the registry rather than the request, which is how every other
     * block on this screen resolves it — core's own
     * Magento\Sales\Block\Adminhtml\Order\AbstractOrder does the same.
     */
    public function getOrder(): ?Order
    {
        $order = $this->registry->registry('current_order');

        return $order instanceof Order ? $order : null;
    }

    /**
     * The note as the shopper typed it, or null when they left it empty.
     *
     * Stored raw and escaped at every render point — see Controller\Note\Save
     * for why sanitising on the way in would corrupt a legitimate note
     * containing an ampersand. The template escapes it.
     */
    public function getCustomerNote(): ?string
    {
        $order = $this->getOrder();

        if ($order === null) {
            return null;
        }

        $note = trim((string) $order->getCustomerNote());

        return $note !== '' ? $note : null;
    }

    /**
     * @inheritDoc
     */
    protected function _toHtml(): string
    {
        return $this->getCustomerNote() === null ? '' : parent::_toHtml();
    }
}
