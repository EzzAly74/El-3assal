<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Controller\Adminhtml\Documenttype;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\PageFactory;
use Spartrak\B2b\Model\DocumentTypeRepository;

class Edit extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_B2b::document_types';

    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory,
        private readonly DocumentTypeRepository $documentTypeRepository
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        try {
            $type = $this->documentTypeRepository->getById((int) $this->getRequest()->getParam('type_id'));
        } catch (NoSuchEntityException) {
            $this->messageManager->addErrorMessage(__('That document no longer exists.'));

            return $this->resultRedirectFactory->create()->setPath('*/*/');
        }

        $page = $this->pageFactory->create();
        $page->setActiveMenu('Spartrak_B2b::document_types');
        $page->getConfig()->getTitle()->prepend($this->documentTypeRepository->label($type));

        return $page;
    }
}
