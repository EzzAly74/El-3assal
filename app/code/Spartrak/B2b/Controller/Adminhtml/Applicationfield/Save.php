<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Controller\Adminhtml\Applicationfield;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Spartrak\B2b\Model\ApplicationField\DataProvider;
use Spartrak\B2b\Model\ApplicationFieldFactory;
use Spartrak\B2b\Model\Form\RegistrationField;
use Spartrak\B2b\Model\Form\Requirement;
use Spartrak\B2b\Model\ResourceModel\ApplicationField as ApplicationFieldResource;

/**
 * Saves one registration number. Only the listed columns are written; the
 * code identifies the row and is never changed. A requirement outside
 * hidden / optional / required is refused rather than normalised, so a
 * tampered post cannot silently hide a field.
 */
class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_B2b::application_fields';

    /** The only columns this form may write, with their length limit. */
    private const TEXT_FIELDS = [
        'label_en' => 128,
        'label_ar' => 128,
        'placeholder_en' => 128,
        'placeholder_ar' => 128,
    ];

    private const REQUIREMENT_FIELDS = ['company_requirement', 'distributor_requirement'];

    public function __construct(
        Context $context,
        private readonly ApplicationFieldFactory $applicationFieldFactory,
        private readonly ApplicationFieldResource $applicationFieldResource,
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

        $code = (string) ($post['code'] ?? '');

        if (!in_array($code, RegistrationField::all(), true)) {
            $this->messageManager->addErrorMessage(__('That field does not exist.'));

            return $redirect->setPath('*/*/');
        }

        try {
            $field = $this->applicationFieldFactory->create();
            $this->applicationFieldResource->load($field, $code);
            $field->setData('code', $code);

            foreach (self::TEXT_FIELDS as $name => $limit) {
                $value = trim(strip_tags((string) ($post[$name] ?? '')));

                if (mb_strlen($value) > $limit) {
                    throw new LocalizedException(__('Keep each label and placeholder to %1 characters.', $limit));
                }

                $field->setData($name, $value);
            }

            if ($field->getData('label_en') === '' || $field->getData('label_ar') === '') {
                throw new LocalizedException(__('Enter the label in both languages.'));
            }

            foreach (self::REQUIREMENT_FIELDS as $name) {
                $value = (string) ($post[$name] ?? '');

                if (!in_array($value, Requirement::all(), true)) {
                    throw new LocalizedException(__('Choose whether each account type is asked for this field.'));
                }

                $field->setData($name, $value);
            }

            $field->setData('sort_order', max(0, (int) ($post['sort_order'] ?? 0)));

            $this->applicationFieldResource->save($field);
            $this->dataPersistor->clear(DataProvider::PERSIST_KEY);
            $this->messageManager->addSuccessMessage(__('The field was saved.'));

            if ($this->getRequest()->getParam('back')) {
                return $redirect->setPath('*/*/edit', ['code' => $code]);
            }

            return $redirect->setPath('*/*/');
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }

        $this->dataPersistor->set(DataProvider::PERSIST_KEY, $post);

        return $redirect->setPath('*/*/edit', ['code' => $code]);
    }
}
