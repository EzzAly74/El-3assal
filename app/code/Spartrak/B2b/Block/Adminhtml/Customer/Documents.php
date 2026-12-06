<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Block\Adminhtml\Customer;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Spartrak\B2b\Model\Document;
use Spartrak\B2b\Model\Document\Storage;
use Spartrak\B2b\Model\DocumentTypeRepository;
use Spartrak\B2b\Model\Locale\BilingualLabel;
use Spartrak\B2b\Model\ResourceModel\DocumentType\CollectionFactory as DocumentTypeCollectionFactory;

/**
 * The documents a B2B applicant uploaded, on the admin customer page, with a
 * download link each — what the reviewer approves or rejects against.
 *
 * Every type's label is looked up, including retired ones, so a document
 * uploaded under a type the admin later deleted still shows its code rather
 * than disappearing from the review.
 */
class Documents extends Template
{
    /** @var array<string, string>|null */
    private ?array $labels = null;

    /**
     * @param Context $context
     * @param Storage $storage
     * @param DocumentTypeCollectionFactory $documentTypeCollectionFactory
     * @param BilingualLabel $bilingualLabel
     * @param TimezoneInterface $timezone
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly Storage $storage,
        private readonly DocumentTypeCollectionFactory $documentTypeCollectionFactory,
        private readonly BilingualLabel $bilingualLabel,
        private readonly TimezoneInterface $timezone,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return Document[]
     */
    public function getDocuments(): array
    {
        $customerId = (int) $this->getRequest()->getParam('id');

        return $customerId > 0 ? $this->storage->forCustomer($customerId) : [];
    }

    public function getTypeLabel(Document $document): string
    {
        if ($this->labels === null) {
            $this->labels = [];

            foreach ($this->documentTypeCollectionFactory->create() as $type) {
                $this->labels[(string) $type->getCode()] = $this->bilingualLabel->choose(
                    (string) $type->getData('label_en'),
                    (string) $type->getData('label_ar'),
                    (string) $type->getCode()
                );
            }
        }

        return $this->labels[$document->getTypeCode()] ?? $document->getTypeCode();
    }

    public function getDownloadUrl(Document $document): string
    {
        return $this->getUrl('spartrak_b2b/document/download', ['document_id' => $document->getDocumentId()]);
    }

    public function formatUploadedAt(Document $document): string
    {
        return $this->timezone->formatDateTime(
            (string) $document->getData('created_at'),
            \IntlDateFormatter::MEDIUM,
            \IntlDateFormatter::SHORT
        );
    }

    public function formatSize(Document $document): string
    {
        $bytes = $document->getFileSize();

        return $bytes >= 1048576
            ? sprintf('%.1f MB', $bytes / 1048576)
            : sprintf('%d KB', max(1, (int) round($bytes / 1024)));
    }
}
