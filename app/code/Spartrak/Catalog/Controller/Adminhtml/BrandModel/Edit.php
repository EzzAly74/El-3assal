<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Controller\Adminhtml\BrandModel;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;
use Spartrak\Catalog\Model\BrandModel\OptionLabels;

/**
 * One brand's model list (the spartrak_catalog_brandmodel_form UI form).
 */
class Edit extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_Catalog::brand_models';

    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory,
        private readonly OptionLabels $optionLabels
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $brandId = (int) $this->getRequest()->getParam('brand');
        $labels = $this->optionLabels->adminLabels(OptionLabels::BRAND);

        if (!isset($labels[$brandId])) {
            $this->messageManager->addErrorMessage(__('This brand no longer exists.'));

            return $this->resultRedirectFactory->create()->setPath('*/*/');
        }

        $page = $this->pageFactory->create();
        $page->setActiveMenu('Spartrak_Catalog::brand_models');
        $page->getConfig()->getTitle()->prepend(__('Models of %1', $labels[$brandId]));

        return $page;
    }
}
