<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model;

use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Spartrak\B2b\Model\Form\Requirement;
use Spartrak\B2b\Model\Locale\BilingualLabel;
use Spartrak\B2b\Model\ResourceModel\DocumentType as DocumentTypeResource;
use Spartrak\B2b\Model\ResourceModel\DocumentType\CollectionFactory;

/**
 * Reads and writes document types, and answers the one question the
 * storefront and the submit check both ask: which documents does this account
 * type upload, and which of them are required?
 */
class DocumentTypeRepository
{
    /** @var array<string, DocumentType[]> per-request memo, keyed by account type */
    private array $shownMemo = [];

    public function __construct(
        private readonly DocumentTypeResource $resource,
        private readonly DocumentTypeFactory $documentTypeFactory,
        private readonly CollectionFactory $collectionFactory,
        private readonly BilingualLabel $bilingualLabel
    ) {
    }

    /**
     * @throws NoSuchEntityException
     */
    public function getById(int $typeId): DocumentType
    {
        $type = $this->documentTypeFactory->create();
        $this->resource->load($type, $typeId);

        if (!$type->getId()) {
            throw new NoSuchEntityException(__('No document type exists with ID "%1".', $typeId));
        }

        return $type;
    }

    /**
     * The active types an account type is asked for, in display order —
     * Step 4's upload slots.
     *
     * @return DocumentType[] keyed by code
     */
    public function shownFor(string $accountType): array
    {
        if (!AccountType::isB2b($accountType)) {
            return [];
        }

        if (isset($this->shownMemo[$accountType])) {
            return $this->shownMemo[$accountType];
        }

        $shown = [];

        /** @var DocumentType $type */
        foreach ($this->collectionFactory->create()->addActiveFilter() as $type) {
            if (Requirement::isShown($type->requirementFor($accountType))) {
                $shown[(string) $type->getCode()] = $type;
            }
        }

        return $this->shownMemo[$accountType] = $shown;
    }

    public function label(DocumentType $type): string
    {
        return $this->bilingualLabel->choose(
            (string) $type->getLabelEn(),
            (string) $type->getLabelAr(),
            (string) $type->getCode()
        );
    }

    /**
     * @throws LocalizedException       when the data is invalid
     * @throws CouldNotSaveException
     */
    public function save(DocumentType $type): DocumentType
    {
        $this->validate($type);

        try {
            $this->resource->save($type);
        } catch (\Exception $exception) {
            throw new CouldNotSaveException(
                __('The document type could not be saved: %1', $exception->getMessage()),
                $exception
            );
        }

        $this->shownMemo = [];

        return $type;
    }

    /**
     * Deleting a type never touches files already uploaded under it: those are
     * evidence an admin reviewed (see etc/db_schema.xml).
     *
     * @throws CouldNotDeleteException
     */
    public function delete(DocumentType $type): void
    {
        try {
            $this->resource->delete($type);
        } catch (\Exception $exception) {
            throw new CouldNotDeleteException(
                __('The document type could not be deleted: %1', $exception->getMessage()),
                $exception
            );
        }

        $this->shownMemo = [];
    }

    /**
     * @throws LocalizedException
     */
    private function validate(DocumentType $type): void
    {
        $code = trim((string) $type->getCode());
        $type->setData('code', $code);

        if (preg_match(DocumentType::CODE_PATTERN, $code) !== 1) {
            throw new LocalizedException(__(
                'The code must be 2-32 lowercase letters, digits or underscores, starting with a letter.'
            ));
        }

        $existing = $this->collectionFactory->create()
            ->addFieldToFilter('code', $code)
            ->setPageSize(1)
            ->getFirstItem();

        if ($existing->getId() && (int) $existing->getId() !== (int) $type->getId()) {
            throw new LocalizedException(__('Another document type already uses the code "%1".', $code));
        }

        // The code cannot change once documents may have been uploaded under
        // it: the uploaded rows store the code, and renaming it would orphan
        // every one of them from its slot.
        if ($type->getId() && $type->getOrigData('code') !== null && $type->getOrigData('code') !== $code) {
            throw new LocalizedException(__('The code of an existing document type cannot be changed.'));
        }

        foreach (['label_en' => __('English label'), 'label_ar' => __('Arabic label')] as $field => $label) {
            $value = trim((string) $type->getData($field));

            if ($value === '') {
                throw new LocalizedException(__('%1 is required.', $label));
            }

            $type->setData($field, mb_substr($value, 0, 128));
        }

        foreach (AccountType::all() as $accountType) {
            $field = $accountType . '_requirement';
            $type->setData($field, Requirement::from($type->getData($field)));
        }

        $type->setData('sort_order', max(0, min(65535, (int) $type->getData('sort_order'))));
        $type->setData('is_active', (int) (bool) $type->getData('is_active'));
    }
}
