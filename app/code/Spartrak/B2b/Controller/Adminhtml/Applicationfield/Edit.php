<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Controller\Adminhtml\Applicationfield;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;
use Spartrak\B2b\Model\Form\FieldRequirements;
use Spartrak\B2b\Model\Form\RegistrationField;

/**
 * One registration number's labels, placeholders and per-type requirement.
 * The `code` must be one of the three fixed fields; there is nothing to
 * create.
 */
class Edit extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_B2b::application_fields';

    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory,
        private readonly FieldRequirements $fieldRequirements
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $code = (string) $this->getRequest()->getParam('code');

        if (!in_array($code, RegistrationField::all(), true)) {
            $this->messageManager->addErrorMessage(__('That field does not exist.'));

            return $this->resultRedirectFactory->create()->setPath('*/*/');
        }

        $page = $this->pageFactory->create();
        $page->setActiveMenu('Spartrak_B2b::application_fields');
        $page->getConfig()->getTitle()->prepend($this->fieldRequirements->label($code));

        return $page;
    }
}
