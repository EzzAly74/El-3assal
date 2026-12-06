<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model;

use Magento\Framework\Model\AbstractModel;
use Spartrak\B2b\Model\Form\Requirement;
use Spartrak\B2b\Model\ResourceModel\DocumentType as DocumentTypeResource;

/**
 * One document an applicant may be asked to upload — "صورة السجل التجاري",
 * "خطاب تفويض", … — and whether each account type is asked for it.
 *
 * Admin-managed under B2B › Application Documents (client rule 2,
 * 2026-12-02). The code is stable and stored on every uploaded file; the
 * labels and requirements may change at any time.
 *
 * @method string getCode()
 * @method string getLabelEn()
 * @method string getLabelAr()
 */
class DocumentType extends AbstractModel
{
    /**
     * Lowercase snake_case, starting with a letter. The code ends up in file
     * paths' metadata and in form field names, so it is held to a shape that
     * is safe in both without escaping.
     */
    public const CODE_PATTERN = '/^[a-z][a-z0-9_]{1,31}$/';

    /** @var string */
    protected $_eventPrefix = 'spartrak_b2b_document_type';

    protected function _construct(): void
    {
        $this->_init(DocumentTypeResource::class);
    }

    public function getTypeId(): ?int
    {
        $value = $this->getData('type_id');

        return $value === null ? null : (int) $value;
    }

    /**
     * hidden | optional | required for this account type.
     */
    public function requirementFor(string $accountType): string
    {
        if (!AccountType::isB2b($accountType)) {
            return Requirement::HIDDEN;
        }

        return Requirement::from($this->getData($accountType . '_requirement'));
    }

    public function isActive(): bool
    {
        return (bool) $this->getData('is_active');
    }

    public function getSortOrder(): int
    {
        return (int) $this->getData('sort_order');
    }
}
