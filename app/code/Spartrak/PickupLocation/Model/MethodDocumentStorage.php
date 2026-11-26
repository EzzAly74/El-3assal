<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Math\Random;

/**
 * Stores the document image an admin attaches to an order's delivery or pickup
 * method — in practice the shipment's بوليصة التأمين.
 *
 * ===========================================================================
 * var/, NOT pub/media — THE OPPOSITE CALL TO VehiclePhotoStorage
 * ===========================================================================
 * VehiclePhotoStorage publishes its file because it is a photograph of the
 * outside of a microbus. This is a shipping document: it carries the customer's
 * name, phone number and destination. So it follows Spartrak_InstaPay's
 * ProofStorage instead — kept outside the web root and streamed by two
 * access-checked controllers, one for the admin (ACL) and one for the customer
 * who owns the order. The cost is a PHP request for an image that is
 * lazy-loaded below the fold of an account page, off every critical path.
 *
 * ===========================================================================
 * WHAT IS ACCEPTED
 * ===========================================================================
 * JPEG, PNG and WebP — what the customer's browser can actually display. HEIC
 * is refused here although the vehicle photo takes it: that one is only ever
 * shown to the admin and the shopper on an iPhone, whereas a document the
 * customer cannot open in Chrome on Android is no document at all.
 *
 * The type is read from the file's own bytes via getimagesizefromstring(), never from the
 * client's MIME type or extension, and the stored name is random — the
 * uploaded name is attacker-controlled and is never used as a path.
 */
class MethodDocumentStorage
{
    /**
     * Relative to var/.
     */
    public const BASE = 'spartrak/pickup/method_document';

    /**
     * 12 MB, matching the vehicle photo: a phone photograph of a paper
     * document is 2-6 MB, and the cap exists so an upload cannot fill the disk.
     */
    public const MAX_BYTES = 12 * 1024 * 1024;

    /**
     * IMAGETYPE_* reported by getimagesize() => [extension, MIME type].
     */
    private const ALLOWED_IMAGE_TYPES = [
        IMAGETYPE_JPEG => ['jpg', 'image/jpeg'],
        IMAGETYPE_PNG => ['png', 'image/png'],
        IMAGETYPE_WEBP => ['webp', 'image/webp'],
    ];

    /**
     * The only shape store() ever produces. Checked on every read, so a value
     * that did not come from store() can never be turned into a path.
     */
    private const RELATIVE_PATH_PATTERN = '#^[a-z0-9]{2}/[a-z0-9]{2}/[a-z0-9]{32}\.(jpg|png|webp)$#';

    private ?WriteInterface $directory = null;

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly Random $random
    ) {
    }

    /**
     * @return string[] extensions, for the file input's accept attribute
     */
    public function getAllowedExtensions(): array
    {
        return array_column(self::ALLOWED_IMAGE_TYPES, 0);
    }

    /**
     * Store one uploaded image and return its path relative to BASE.
     *
     * @param array{name?: string, type?: string, tmp_name?: string, size?: int, error?: int} $file
     *        one entry of $_FILES
     * @throws LocalizedException when the upload failed, is too large, or is not
     *         a supported image
     */
    public function store(array $file): string
    {
        $this->assertUploadSucceeded($file);

        $contents = file_get_contents($file['tmp_name']);

        if ($contents === false) {
            throw new LocalizedException(__('We could not read the uploaded image. Please try again.'));
        }

        $extension = $this->resolveExtension($contents);
        $name = $this->random->getRandomString(32, Random::CHARS_LOWERS . Random::CHARS_DIGITS);
        $shard = substr($name, 0, 2) . '/' . substr($name, 2, 2);
        $relative = $shard . '/' . $name . '.' . $extension;

        $directory = $this->getDirectory();
        $directory->create(self::BASE . '/' . $shard);
        $directory->writeFile(self::BASE . '/' . $relative, $contents);

        return $relative;
    }

    /**
     * The stored bytes and their MIME type, for the two streaming controllers.
     *
     * @return array{contents: string, type: string}
     * @throws \RuntimeException when the path is not one store() produced or
     *         the file is gone
     */
    public function read(string $relative): array
    {
        if (preg_match(self::RELATIVE_PATH_PATTERN, $relative, $match) !== 1) {
            throw new \RuntimeException('Not a method document path.');
        }

        $extension = $match[1];
        $contents = $this->getDirectory()->readFile(self::BASE . '/' . $relative);

        foreach (self::ALLOWED_IMAGE_TYPES as [$allowedExtension, $type]) {
            if ($allowedExtension === $extension) {
                return ['contents' => $contents, 'type' => $type];
            }
        }

        throw new \RuntimeException('Unsupported method document type.');
    }

    /**
     * Remove a document that has been replaced or removed.
     *
     * Failure is swallowed for the reason VehiclePhotoStorage::deleteQuietly()
     * gives: the order already points elsewhere, so a stale file on disk is
     * litter, and failing the admin's save over it would be wrong.
     */
    public function deleteQuietly(string $relative): void
    {
        if (preg_match(self::RELATIVE_PATH_PATTERN, $relative) !== 1) {
            return;
        }

        try {
            $this->getDirectory()->delete(self::BASE . '/' . $relative);
        } catch (\Exception) {
            return;
        }
    }

    /**
     * @param array{name?: string, type?: string, tmp_name?: string, size?: int, error?: int} $file
     * @throws LocalizedException
     */
    private function assertUploadSucceeded(array $file): void
    {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;

        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE
            || (int) ($file['size'] ?? 0) > self::MAX_BYTES
        ) {
            throw new LocalizedException(__('That image is too large. Please upload one under 12 MB.'));
        }

        if ($error !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new LocalizedException(__('The image did not upload. Please try again.'));
        }
    }

    /**
     * The extension to store the file under, decided from its own bytes.
     *
     * @throws LocalizedException
     */
    private function resolveExtension(string $contents): string
    {
        $info = $contents === '' ? false : getimagesizefromstring($contents);

        if (is_array($info) && isset(self::ALLOWED_IMAGE_TYPES[$info[2]])) {
            return self::ALLOWED_IMAGE_TYPES[$info[2]][0];
        }

        throw new LocalizedException(__('That file is not a supported image. Please upload a JPG, PNG or WebP image.'));
    }

    private function getDirectory(): WriteInterface
    {
        if ($this->directory === null) {
            $this->directory = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        }

        return $this->directory;
    }
}
