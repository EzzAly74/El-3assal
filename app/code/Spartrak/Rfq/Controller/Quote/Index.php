<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Controller\Quote;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;
use Spartrak\Rfq\Controller\AbstractAction;
use Spartrak\Rfq\Model\Access;

/**
 * /rfq/quote — «عروض الأسعار» (Figma B1 / B1·e), an account page with the
 * rail. The list is ViewModel\QuoteList.
 */
class Index extends AbstractAction implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        Access $access,
        private readonly PageFactory $pageFactory
    ) {
        parent::__construct($context, $access);
    }

    public function execute(): ResultInterface
    {
        $refused = $this->refuse();

        if ($refused !== null) {
            return $refused;
        }

        $page = $this->pageFactory->create();
        $page->getConfig()->getTitle()->set(__('Quotations'));

        return $page;
    }
}
