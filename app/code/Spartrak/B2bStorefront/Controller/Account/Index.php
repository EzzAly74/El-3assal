<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Controller\Account;

use Magento\Customer\Controller\AccountInterface;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;

/**
 * My Account › "حساب الأعمال" (Figma 1597:78295 / 1650:62406).
 *
 * AccountInterface is the marker core's own account pages carry: the Customer
 * module's authentication plugin sends a guest to sign in and back here,
 * exactly as it does for /customer/account. The page renders every state from
 * ViewModel\BusinessAccount; this controller decides nothing.
 */
class Index extends Action implements HttpGetActionInterface, AccountInterface
{
    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $page = $this->pageFactory->create();
        $page->getConfig()->getTitle()->set(__('Business account'));

        return $page;
    }
}
