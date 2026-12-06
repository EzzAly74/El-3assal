<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Controller\Adminhtml\Application;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\PageFactory;
use Spartrak\B2b\Model\Customer\AccountReader;

/**
 * B2B › Applications › Review: one submitted application, read-only, with
 * Approve and "Request changes" (per-field and per-document notes).
 *
 * Reading needs `applications`; the two decisions post to Approve/Reject,
 * which each require `review` — the page hides the forms from an admin
 * without it (Block\Adminhtml\Application\Review::canDecide()).
 */
class Review extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_B2b::applications';

    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AccountReader $accountReader
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $customerId = (int) $this->getRequest()->getParam('id');

        try {
            $customer = $this->customerRepository->getById($customerId);
        } catch (NoSuchEntityException) {
            $this->messageManager->addErrorMessage(__('That customer no longer exists.'));

            return $this->resultRedirectFactory->create()->setPath('spartrak_b2b/application/index');
        }

        if (!$this->accountReader->isSubmitted($customer)) {
            $this->messageManager->addNoticeMessage(
                __('This customer has not submitted a business application, so there is nothing to review.')
            );

            return $this->resultRedirectFactory->create()->setPath('customer/index/edit', ['id' => $customerId]);
        }

        $page = $this->pageFactory->create();
        $page->setActiveMenu('Spartrak_B2b::applications');
        $page->getConfig()->getTitle()->prepend(__('Review Business Application'));

        return $page;
    }
}
