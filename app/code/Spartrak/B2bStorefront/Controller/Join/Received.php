<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Controller\Join;

use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;
use Spartrak\B2bStorefront\ViewModel\Received as ReceivedViewModel;

/**
 * GET /business/join/received — "استلمنا طلبك" (Figma 1618:51998 / 1618:53173).
 *
 * Rendered from the saved application, so refreshing it is harmless. Only a
 * pending applicant has something to see here; anyone else goes to the
 * wizard, which itself sends a decided applicant to their account.
 */
class Received extends Action implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory,
        private readonly ReceivedViewModel $received
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        if (!$this->received->isPending()) {
            return $this->resultRedirectFactory->create()->setPath('business/join');
        }

        $page = $this->pageFactory->create();
        $page->getConfig()->getTitle()->set(__('We received your request'));

        return $page;
    }
}
