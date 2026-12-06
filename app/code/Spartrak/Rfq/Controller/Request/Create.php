<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Controller\Request;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;
use Spartrak\Rfq\Controller\AbstractAction;
use Spartrak\Rfq\Model\Access;

/**
 * /rfq/request/create — «طلب عرض سعر» (Figma A1–A3). The page is
 * ViewModel\RequestForm; this only checks who is asking.
 */
class Create extends AbstractAction implements HttpGetActionInterface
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
        $page->getConfig()->getTitle()->set(__('Request a quotation'));

        return $page;
    }
}
