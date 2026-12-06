<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Controller\Adminhtml\Documenttype;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Spartrak\B2b\Model\DocumentType\DataProvider;
use Spartrak\B2b\Model\DocumentTypeFactory;
use Spartrak\B2b\Model\DocumentTypeRepository;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_B2b::document_types';

    /** The only columns this form may write. */
    private const FIELDS = [
        'code', 'label_en', 'label_ar', 'company_requirement', 'distributor_requirement', 'sort_order', 'is_active',
    ];

    public function __construct(
        Context $context,
        private readonly DocumentTypeRepository $documentTypeRepository,
        private readonly DocumentTypeFactory $documentTypeFactory,
        private readonly DataPersistorInterface $dataPersistor
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $redirect = $this->resultRedirectFactory->create();
        $post = $this->getRequest()->getPostValue();

        if (!is_array($post) || $post === []) {
            return $redirect->setPath('*/*/');
        }

        $typeId = (int) ($post['type_id'] ?? 0);

        try {
            $type = $typeId > 0
                ? $this->documentTypeRepository->getById($typeId)
                : $this->documentTypeFactory->create();

            foreach (self::FIELDS as $field) {
                if (array_key_exists($field, $post) && is_scalar($post[$field])) {
                    $type->setData($field, (string) $post[$field]);
                }
            }

            $this->documentTypeRepository->save($type);
            $this->dataPersistor->clear(DataProvider::PERSIST_KEY);
            $this->messageManager->addSuccessMessage(__('The document was saved.'));

            if ($this->getRequest()->getParam('back')) {
                return $redirect->setPath('*/*/edit', ['type_id' => $type->getId()]);
            }

            return $redirect->setPath('*/*/');
        } catch (NoSuchEntityException) {
            $this->messageManager->addErrorMessage(__('That document no longer exists.'));

            return $redirect->setPath('*/*/');
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }

        $this->dataPersistor->set(DataProvider::PERSIST_KEY, $post);

        return $typeId > 0
            ? $redirect->setPath('*/*/edit', ['type_id' => $typeId])
            : $redirect->setPath('*/*/new');
    }
}
