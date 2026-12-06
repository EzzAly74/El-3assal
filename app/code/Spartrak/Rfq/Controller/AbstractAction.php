<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Controller;

use Magento\Customer\Controller\AccountInterface;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\Controller\Result\Redirect;
use Spartrak\Rfq\Model\Access;

/**
 * Every quotation page and action.
 *
 * AccountInterface sends a guest to sign in and back (the Customer module's
 * authentication plugin, as for /customer/account). A signed-in customer
 * without an approved business account is sent to «حساب الأعمال», which says
 * where their account stands; nothing here is shown to them.
 */
abstract class AbstractAction extends Action implements AccountInterface
{
    public function __construct(
        Context $context,
        protected readonly Access $access
    ) {
        parent::__construct($context);
    }

    /**
     * A redirect away when the customer may not use quotations, else null.
     */
    protected function refuse(): ?Redirect
    {
        if ($this->access->isAllowed()) {
            return null;
        }

        return $this->resultRedirectFactory->create()->setPath('business/account');
    }

    protected function customerId(): int
    {
        return (int) $this->access->businessCustomer()?->getId();
    }

    protected function toQuote(int $requestId): Redirect
    {
        return $this->resultRedirectFactory->create()->setPath('rfq/quote/view', ['id' => $requestId]);
    }
}
