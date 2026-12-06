<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Controller\Quote;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\PageFactory;
use Spartrak\Rfq\Controller\AbstractAction;
use Spartrak\Rfq\Model\Access;
use Spartrak\Rfq\Model\RequestRepository;
use Spartrak\Rfq\Model\Storefront\CurrentQuote;

/**
 * /rfq/quote/view/id/N — one quotation (Figma B2–B7, D1–D5). Somebody else's
 * id is "not found", never "forbidden" (RequestRepository::getForCustomer()).
 */
class View extends AbstractAction implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        Access $access,
        private readonly PageFactory $pageFactory,
        private readonly RequestRepository $repository,
        private readonly CurrentQuote $currentQuote
    ) {
        parent::__construct($context, $access);
    }

    public function execute(): ResultInterface
    {
        $refused = $this->refuse();

        if ($refused !== null) {
            return $refused;
        }

        try {
            $request = $this->repository->getForCustomer((int) $this->getRequest()->getParam('id'), $this->customerId());
        } catch (NoSuchEntityException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());

            return $this->resultRedirectFactory->create()->setPath('rfq/quote');
        }

        $this->currentQuote->set($request);

        $page = $this->pageFactory->create();
        $page->getConfig()->getTitle()->set(__('Quotation %1', $request->getIncrementId()));

        return $page;
    }
}
