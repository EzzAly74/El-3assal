<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Controller\Adminhtml\Tier;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\PageFactory;
use Spartrak\B2bPricing\Model\TierRepository;

class Edit extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_B2bPricing::tiers';

    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory,
        private readonly TierRepository $tierRepository
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $tierId = (int) $this->getRequest()->getParam('tier_id');

        try {
            $tier = $this->tierRepository->getById($tierId);
        } catch (NoSuchEntityException $e) {
            $this->messageManager->addErrorMessage(__('That tier no longer exists.'));

            return $this->resultRedirectFactory->create()->setPath('*/*/');
        }

        $page = $this->pageFactory->create();
        $page->setActiveMenu('Spartrak_B2bPricing::tiers');
        $page->getConfig()->getTitle()->prepend(__('Tier "%1"', $tier->getCode()));

        return $page;
    }
}
