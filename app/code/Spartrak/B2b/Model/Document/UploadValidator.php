<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Document;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Filesystem\Driver\File\Mime;

/**
 * The checks an uploaded document must pass BEFORE it is moved anywhere.
 *
 * Registered on Magento's Uploader as a validate callback, which receives the
 * temporary file's path — the real bytes, not the client's claims about them.
 *
 * WHY THE CONTENT TYPE IS SNIFFED
 * ===============================
 * Both the extension and the browser-supplied `type` are whatever the client
 * says. Mime::getMimeType() reads the file's magic bytes. A file must pass
 * BOTH checks, and they must agree: a PHP script renamed to `.pdf` fails
 * here, and so does a real PNG renamed to `.pdf`. The admin then downloads
 * exactly the kind of file the extension says it is.
 */
class UploadValidator
{
    /** Extension => content type it must carry. */
    public const ALLOWED = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
    ];

    private int $maxBytes = 0;

    private string $extension = '';

    private string $detectedMime = '';

    public function __construct(
        private readonly Mime $mime,
        private readonly FileDriver $fileDriver
    ) {
    }

    /**
     * Arm the validator for one upload. Called by Storage before save().
     */
    public function prepare(string $extension, int $maxBytes): void
    {
        $this->extension = strtolower($extension);
        $this->maxBytes = $maxBytes;
        $this->detectedMime = '';
    }

    /**
     * The Uploader's validate callback.
     *
     * @throws LocalizedException
     */
    public function validate(string $temporaryPath): void
    {
        if (!isset(self::ALLOWED[$this->extension])) {
            throw new LocalizedException(__('Only PDF, JPG or PNG files are accepted.'));
        }

        $size = (int) ($this->fileDriver->stat($temporaryPath)['size'] ?? 0);

        if ($size <= 0) {
            throw new LocalizedException(__('The file is empty.'));
        }

        if ($this->maxBytes > 0 && $size > $this->maxBytes) {
            throw new LocalizedException(__(
                'The file is larger than %1 MB.',
                (int) round($this->maxBytes / 1048576)
            ));
        }

        $detected = strtolower($this->mime->getMimeType($temporaryPath));

        if ($detected !== self::ALLOWED[$this->extension]) {
            throw new LocalizedException(__('Only PDF, JPG or PNG files are accepted.'));
        }

        $this->detectedMime = $detected;
    }

    public function detectedMime(): string
    {
        return $this->detectedMime;
    }
}
