<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\File;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem\Driver\File\Mime;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Phrase;

/**
 * Accepts a file by its extension AND by its content, sniffed (finfo), never
 * by the browser's claim (Figma A2·e: «الملف لازم يكون Excel (xlsx أو xls)»).
 *
 * The content types are lists because libmagic answers differently across
 * versions: an .xlsx is a zip container, reported as the OOXML type by
 * current libmagic and as application/zip or octet-stream by older ones; an
 * .xls is an OLE compound file (vnd.ms-excel, CDFV2, x-ole-storage).
 *
 * Armed for one upload by Storage (arm()), then called by the Uploader as its
 * validate callback, like Spartrak_B2b's document validator.
 */
class UploadValidator
{
    public const KIND_REQUEST = 'request';
    public const KIND_QUOTATION = 'quotation';

    /** @var array<string, array<string, string[]>> kind => extension => accepted sniffed types */
    public const ALLOWED = [
        self::KIND_REQUEST => [
            'xlsx' => [
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/zip',
                'application/octet-stream',
            ],
            'xls' => [
                'application/vnd.ms-excel',
                'application/cdfv2',
                'application/x-ole-storage',
                'application/octet-stream',
            ],
        ],
        self::KIND_QUOTATION => [
            'pdf' => ['application/pdf'],
        ],
    ];

    private string $kind = self::KIND_REQUEST;

    private string $extension = '';

    private int $maxBytes = 0;

    private string $detectedMime = '';

    public function __construct(
        private readonly Mime $mime,
        private readonly FileDriver $fileDriver
    ) {
    }

    /**
     * @throws LocalizedException when the extension alone already rules the file out
     */
    public function arm(string $kind, string $extension, int $maxBytes): void
    {
        $this->kind = $kind;
        $this->extension = strtolower($extension);
        $this->maxBytes = $maxBytes;
        $this->detectedMime = '';

        if (!isset(self::ALLOWED[$kind][$this->extension])) {
            throw new LocalizedException($this->wrongType());
        }
    }

    /**
     * The Uploader's validate callback.
     *
     * @throws LocalizedException
     */
    public function validate(string $temporaryPath): void
    {
        $accepted = self::ALLOWED[$this->kind][$this->extension] ?? null;

        if ($accepted === null) {
            throw new LocalizedException($this->wrongType());
        }

        $size = (int) ($this->fileDriver->stat($temporaryPath)['size'] ?? 0);

        if ($size <= 0) {
            throw new LocalizedException(__('The file is empty.'));
        }

        if ($this->maxBytes > 0 && $size > $this->maxBytes) {
            throw new LocalizedException(__('The file is larger than %1 MB.', (int) round($this->maxBytes / 1048576)));
        }

        $detected = strtolower($this->mime->getMimeType($temporaryPath));

        if (!in_array($detected, $accepted, true)) {
            throw new LocalizedException($this->wrongType());
        }

        $this->detectedMime = $detected;
    }

    public function detectedMime(): string
    {
        return $this->detectedMime;
    }

    private function wrongType(): Phrase
    {
        return $this->kind === self::KIND_QUOTATION
            ? __('The quotation must be a PDF file.')
            : __('The file must be Excel (xlsx or xls). Upload it again.');
    }
}
