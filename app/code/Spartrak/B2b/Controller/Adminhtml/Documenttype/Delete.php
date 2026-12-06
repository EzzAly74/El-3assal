<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Controller\Adminhtml\Documenttype;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Spartrak\B2b\Model\DocumentTypeRepository;

/**
 * POST only — a GET link that deletes is one a prefetcher can follow.
 */
class Delete extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_B2b::document_types';

    public function __construct(
        Context $context,
        private readonly DocumentTypeRepository $documentTypeRepository
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        try {
            $type = $this->documentTypeRepository->getById((int) $this->getRequest()->getParam('type_id'));
            $this->documentTypeRepository->delete($type);
            $this->messageManager->addSuccessMessage(__('The document was deleted.'));
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/');
    }
}
