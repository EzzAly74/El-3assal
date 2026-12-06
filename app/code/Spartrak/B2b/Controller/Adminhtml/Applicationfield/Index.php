<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Controller\Adminhtml\Applicationfield;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;

/**
 * B2B › Application Fields: the registration numbers of Step 3 (رقم السجل
 * التجاري, رقم البطاقة الضريبية, رقم التفويض). Three fixed rows, edited only.
 */
class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_B2b::application_fields';

    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory
    ) {
        parent::__construct($context);
    }

    public function execute(): Page
    {
        $page = $this->pageFactory->create();
        $page->setActiveMenu('Spartrak_B2b::application_fields');
        $page->getConfig()->getTitle()->prepend(__('Application Fields'));

        return $page;
    }
}
