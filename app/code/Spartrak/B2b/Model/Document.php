<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model;

use Magento\Framework\Model\AbstractModel;
use Spartrak\B2b\Model\ResourceModel\Document as DocumentResource;

/**
 * One file an applicant uploaded for one document slot.
 *
 * Written only by Model\Document\Storage, which owns the file on disk that
 * the row points at. Nothing else may create, move or delete either half.
 */
class Document extends AbstractModel
{
    /** @var string */
    protected $_eventPrefix = 'spartrak_b2b_document';

    protected function _construct(): void
    {
        $this->_init(DocumentResource::class);
    }

    public function getDocumentId(): ?int
    {
        $value = $this->getData('document_id');

        return $value === null ? null : (int) $value;
    }

    public function getCustomerId(): int
    {
        return (int) $this->getData('customer_id');
    }

    public function getTypeCode(): string
    {
        return (string) $this->getData('type_code');
    }

    public function getOriginalName(): string
    {
        return (string) $this->getData('original_name');
    }

    /**
     * Relative to var/. Never rendered anywhere.
     */
    public function getFilePath(): string
    {
        return (string) $this->getData('file_path');
    }

    public function getMimeType(): string
    {
        return (string) $this->getData('mime_type');
    }

    public function getFileSize(): int
    {
        return (int) $this->getData('file_size');
    }

    /**
     * UTC, as the database stores it ('Y-m-d H:i:s'). Compared against a
     * review flag's own created_at to tell whether the file was replaced
     * after the admin flagged it (Model\Application\ReviewFlags).
     */
    public function getCreatedAt(): string
    {
        return (string) $this->getData('created_at');
    }

    public function isImage(): bool
    {
        return str_starts_with($this->getMimeType(), 'image/');
    }
}
