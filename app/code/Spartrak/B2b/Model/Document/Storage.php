<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Document;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\File\UploaderFactory;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\Document;
use Spartrak\B2b\Model\DocumentFactory;
use Spartrak\B2b\Model\ResourceModel\Document as DocumentResource;
use Spartrak\B2b\Model\ResourceModel\Document\CollectionFactory;

/**
 * The only writer of application documents — the database row AND the file.
 *
 * ===========================================================================
 * WHERE THE FILES LIVE
 * ===========================================================================
 * var/spartrak_b2b/documents/<customer_id>/<32 random hex>.<ext>
 *
 * Under var/, never pub/. A commercial register or a tax card identifies a
 * business; a URL that serves one without an ownership check is a data leak
 * the moment it is guessed, logged or shared. The random name means even the
 * path reveals nothing, and every read goes through a controller that checks
 * who is asking (storefront: the owner; admin: Spartrak_B2b::applications).
 *
 * ===========================================================================
 * ONE FILE PER SLOT
 * ===========================================================================
 * Figma draws one file per document ("Uploaded" chip with a remove X). A new
 * upload to a filled slot REPLACES the old one: the new row is written first,
 * then the old rows and their files are removed, so a failure at any point
 * leaves the shopper with at least one file in the slot, never zero.
 */
class Storage
{
    public const BASE_PATH = 'spartrak_b2b/documents';

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly UploaderFactory $uploaderFactory,
        private readonly UploadValidator $uploadValidator,
        private readonly DocumentFactory $documentFactory,
        private readonly DocumentResource $documentResource,
        private readonly CollectionFactory $collectionFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Store the file posted under `$fileId` as this customer's document for
     * `$typeCode`, replacing any previous one.
     *
     * The CALLER decides whether this customer may upload this type at all
     * (Application\Draft::uploadDocument). This class only decides whether
     * the file itself is acceptable.
     *
     * @throws LocalizedException with a shopper-facing message
     */
    public function store(int $customerId, string $typeCode, string $fileId, int $maxBytes): Document
    {
        try {
            $uploader = $this->uploaderFactory->create(['fileId' => $fileId]);
        } catch (\Exception $e) {
            // \DomainException('The file was not uploaded.') — nothing arrived,
            // or PHP rejected it (upload_max_filesize) before we ever saw it.
            throw new LocalizedException(__('The file could not be uploaded. Please try again.'), $e);
        }

        $extension = strtolower((string) $uploader->getFileExtension());

        if (!isset(UploadValidator::ALLOWED[$extension])) {
            throw new LocalizedException(__('Only PDF, JPG or PNG files are accepted.'));
        }

        $this->uploadValidator->prepare($extension, $maxBytes);
        $uploader->setAllowedExtensions(array_keys(UploadValidator::ALLOWED));
        $uploader->addValidateCallback('spartrak_b2b_document', $this->uploadValidator, 'validate');
        $uploader->setAllowRenameFiles(false);
        $uploader->setFilesDispersion(false);
        $uploader->setAllowCreateFolders(true);

        $relativeDir = self::BASE_PATH . '/' . $customerId;
        $storedName = bin2hex(random_bytes(16)) . '.' . $extension;

        $var = $this->varDirectory();

        try {
            $result = $uploader->save($var->getAbsolutePath($relativeDir), $storedName);
        } catch (LocalizedException $e) {
            // UploadValidator's messages are written for the shopper.
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error('Spartrak_B2b: document upload failed', ['exception' => $e]);

            throw new LocalizedException(__('The file could not be uploaded. Please try again.'), $e);
        }

        if (!is_array($result)) {
            throw new LocalizedException(__('The file could not be uploaded. Please try again.'));
        }

        $relativePath = $relativeDir . '/' . $storedName;
        $previous = $this->forCustomer($customerId, $typeCode);

        $document = $this->documentFactory->create();
        $document->setData([
            'customer_id' => $customerId,
            'type_code' => $typeCode,
            'original_name' => $this->displayName((string) ($result['name'] ?? ''), $extension),
            'file_path' => $relativePath,
            'mime_type' => $this->uploadValidator->detectedMime(),
            'file_size' => (int) ($var->stat($relativePath)['size'] ?? 0),
        ]);

        try {
            $this->documentResource->save($document);
        } catch (\Exception $e) {
            $this->removeFile($relativePath);
            $this->logger->error('Spartrak_B2b: document row could not be saved', ['exception' => $e]);

            throw new LocalizedException(__('The file could not be uploaded. Please try again.'), $e);
        }

        foreach ($previous as $old) {
            $this->delete($old);
        }

        return $document;
    }

    /**
     * This customer's documents, keyed by type code (the newest wins if a
     * slot somehow holds more than one).
     *
     * @return array<string, Document>
     */
    public function documentsFor(int $customerId): array
    {
        $documents = [];

        /** @var Document $document */
        foreach ($this->collectionFactory->create()->addCustomerFilter($customerId) as $document) {
            $documents[$document->getTypeCode()] = $document;
        }

        return $documents;
    }

    /**
     * @return Document[]
     */
    public function forCustomer(int $customerId, ?string $typeCode = null): array
    {
        $collection = $this->collectionFactory->create()->addCustomerFilter($customerId);

        if ($typeCode !== null) {
            $collection->addFieldToFilter('type_code', $typeCode);
        }

        return array_values($collection->getItems());
    }

    public function getById(int $documentId): ?Document
    {
        $document = $this->documentFactory->create();
        $this->documentResource->load($document, $documentId);

        return $document->getId() ? $document : null;
    }

    public function delete(Document $document): void
    {
        $path = $document->getFilePath();
        $this->documentResource->delete($document);
        $this->removeFile($path);
    }

    /**
     * Every file of one customer, for when the customer is deleted. The rows
     * go by foreign-key cascade; the files cannot.
     */
    public function removeCustomerDirectory(int $customerId): void
    {
        $directory = self::BASE_PATH . '/' . $customerId;

        try {
            $var = $this->varDirectory();
            if ($var->isExist($directory)) {
                $var->delete($directory);
            }
        } catch (\Exception $e) {
            $this->logger->error(
                'Spartrak_B2b: could not remove documents of deleted customer ' . $customerId,
                ['exception' => $e]
            );
        }
    }

    /**
     * Absolute path for streaming to an authorised reader.
     */
    public function absolutePath(Document $document): string
    {
        return $this->varDirectory()->getAbsolutePath($document->getFilePath());
    }

    /**
     * The file's bytes, for streaming to an authorised reader. Bounded by the
     * upload ceiling (at most 20 MB, Model\Config::documentMaxBytes()).
     *
     * @throws \Magento\Framework\Exception\FileSystemException
     */
    public function read(Document $document): string
    {
        return $this->varDirectory()->readFile($document->getFilePath());
    }

    public function fileExists(Document $document): bool
    {
        $path = $document->getFilePath();

        return $path !== '' && $this->varDirectory()->isFile($path);
    }

    private function removeFile(string $relativePath): void
    {
        try {
            $var = $this->varDirectory();
            if ($relativePath !== '' && $var->isFile($relativePath)) {
                $var->delete($relativePath);
            }
        } catch (\Exception $e) {
            // An orphaned file is a storage cost, not a correctness problem:
            // nothing points at it any more. Log it and keep the request alive.
            $this->logger->warning(
                'Spartrak_B2b: could not delete document file ' . $relativePath,
                ['exception' => $e]
            );
        }
    }

    /**
     * The name shown on the file chip and in the admin. Display only — the
     * file on disk never carries it.
     */
    private function displayName(string $name, string $extension): string
    {
        // Last path segment: some browsers send a full client path.
        $name = str_replace('\\', '/', $name);
        $slash = strrpos($name, '/');
        $name = $slash === false ? $name : substr($name, $slash + 1);
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $name));

        if ($name === '') {
            $name = 'document.' . $extension;
        }

        return mb_substr($name, 0, 255);
    }

    private function varDirectory(): WriteInterface
    {
        return $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
    }
}
