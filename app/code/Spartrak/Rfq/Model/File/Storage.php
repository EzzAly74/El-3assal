<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\File;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\MediaStorage\Model\File\UploaderFactory;
use Psr\Log\LoggerInterface;
use Spartrak\Rfq\Model\ResourceModel\File as FileResource;

/**
 * The request's files, under var/spartrak_rfq/<request id>/ — NEVER under
 * pub/. They are read only through ownership-checked controllers (the
 * customer's `rfq/file/download`, the admin's `spartrak_rfq/request/download`).
 *
 * The stored name is random; the shopper's own name is kept only as a label.
 * The file is never parsed: Figma's «بأي شكل» means a person reads it.
 */
class Storage
{
    public const BASE_PATH = 'spartrak_rfq';

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly UploaderFactory $uploaderFactory,
        private readonly UploadValidator $validator,
        private readonly FileResource $fileResource,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Stores the uploaded field as the request's file of that kind, replacing
     * the previous one.
     *
     * @throws LocalizedException
     */
    public function store(int $requestId, string $kind, string $fileId, int $maxBytes): int
    {
        try {
            $uploader = $this->uploaderFactory->create(['fileId' => $fileId]);
        } catch (\Exception $e) {
            throw new LocalizedException(__('The file could not be uploaded. Please try again.'), $e);
        }

        $extension = strtolower((string) $uploader->getFileExtension());
        $this->validator->arm($kind, $extension, $maxBytes);

        $uploader->setAllowedExtensions(array_keys(UploadValidator::ALLOWED[$kind]));
        $uploader->addValidateCallback('spartrak_rfq_file', $this->validator, 'validate');
        $uploader->setAllowRenameFiles(false);
        $uploader->setFilesDispersion(false);
        $uploader->setAllowCreateFolders(true);

        $relativeDir = self::BASE_PATH . '/' . $requestId;
        $storedName = bin2hex(random_bytes(16)) . '.' . $extension;
        $var = $this->varDirectory();

        try {
            $result = $uploader->save($var->getAbsolutePath($relativeDir), $storedName);
        } catch (LocalizedException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error('Spartrak_Rfq: file upload failed', ['exception' => $e]);

            throw new LocalizedException(__('The file could not be uploaded. Please try again.'), $e);
        }

        if (!is_array($result)) {
            throw new LocalizedException(__('The file could not be uploaded. Please try again.'));
        }

        $relativePath = $relativeDir . '/' . $storedName;
        $previous = $this->fileResource->forRequest($requestId)[$kind] ?? null;

        $savedId = $this->fileResource->add($requestId, [
            'type' => $kind,
            'original_name' => $this->displayName((string) ($result['name'] ?? ''), $extension),
            'file_path' => $relativePath,
            'mime_type' => $this->validator->detectedMime(),
            'file_size' => (int) ($var->stat($relativePath)['size'] ?? 0),
        ]);

        if ($previous !== null) {
            $this->remove($previous);
        }

        return $savedId;
    }

    /**
     * @param array<string, mixed> $file
     */
    public function read(array $file): string
    {
        return $this->varDirectory()->readFile((string) $file['file_path']);
    }

    /**
     * Where the stored file is on disk, for readers that stream from a path
     * (the admin's "import the customer's sheet").
     *
     * @param array<string, mixed> $file
     */
    public function absolutePath(array $file): string
    {
        return $this->varDirectory()->getAbsolutePath((string) $file['file_path']);
    }

    /**
     * @param array<string, mixed> $file
     */
    public function exists(array $file): bool
    {
        return $this->varDirectory()->isFile((string) $file['file_path']);
    }

    /**
     * @param array<string, mixed> $file
     */
    public function remove(array $file): void
    {
        $this->fileResource->delete((int) $file['file_id']);

        try {
            $this->varDirectory()->delete((string) $file['file_path']);
        } catch (\Exception $e) {
            $this->logger->warning('Spartrak_Rfq: could not delete ' . $file['file_path'], ['exception' => $e]);
        }
    }

    /**
     * The name the shopper sees: theirs, without any path or control
     * characters, with the real extension.
     */
    private function displayName(string $name, string $extension): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $base = (string) preg_replace('/[\x00-\x1F\x7F]+/u', '', pathinfo($base, PATHINFO_FILENAME));
        $base = mb_substr(trim($base), 0, 200);

        return ($base !== '' ? $base : 'file') . '.' . $extension;
    }

    private function varDirectory(): WriteInterface
    {
        return $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
    }
}
