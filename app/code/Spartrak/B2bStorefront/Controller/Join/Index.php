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
use Spartrak\B2bStorefront\Model\ApplicationState;

/**
 * GET /business/join — the join wizard (Figma 1618:51416 / mobile 1650:62403).
 *
 * Open to guests (four steps) and signed-in shoppers (three: no login step).
 * A draft resumes where it left off. Someone who has already SUBMITTED has
 * nothing to fill in here and is sent to their account instead.
 *
 * Not full-page cached (cacheable="false" in its layout): the page carries the
 * shopper's own draft. The header and footer are unaffected — they are cached
 * blocks of every other page.
 */
class Index extends Action implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory,
        private readonly ApplicationState $applicationState
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        if ($this->applicationState->isSubmitted()) {
            return $this->resultRedirectFactory->create()->setPath('business/account');
        }

        $page = $this->pageFactory->create();
        $page->getConfig()->getTitle()->set(__('Join as a distributor or company'));

        return $page;
    }
}
