<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Controller\Adminhtml\Request;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\PageFactory;
use Spartrak\Rfq\Model\RequestRepository;

/**
 * B2B › Quotations › a request: the customer's file and note, the pricing
 * form, and — while a better price is requested — the answer form. Reading
 * needs `requests`; Save and Answer check their own resources.
 */
class Edit extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_Rfq::requests';

    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory,
        private readonly RequestRepository $repository
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        try {
            $request = $this->repository->get((int) $this->getRequest()->getParam('id'));
        } catch (NoSuchEntityException) {
            $this->messageManager->addErrorMessage(__('This quotation no longer exists.'));

            return $this->resultRedirectFactory->create()->setPath('spartrak_rfq/request/index');
        }

        $page = $this->pageFactory->create();
        $page->setActiveMenu('Spartrak_Rfq::requests');
        $page->getConfig()->getTitle()->prepend(__('Quotation %1', $request->getIncrementId()));

        return $page;
    }
}
