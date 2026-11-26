<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Controller\Adminhtml\Product;

use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\LocalizedException;

/**
 * Receives ONE file into the admin's upload batch: the sheet (kind=sheet) or
 * a photo (kind=photo). One file per request is what lets the page upload
 * thousands of photos with no server upload limit in the way, and retry one
 * that failed without resending the rest.
 *
 * A file PHP itself refused (too large for upload_max_filesize or
 * post_max_size, interrupted, no temp folder) is reported as exactly that,
 * before Magento's uploader turns it into a generic "file was not uploaded".
 */
class Upload extends AbstractBatchAction
{
    private const FIELD = 'file';

    protected function handle(string $batchId): array
    {
        $this->assertReceived();

        return match ((string) $this->getRequest()->getParam('kind')) {
            'sheet' => ['name' => $this->batch->addSheet($batchId, self::FIELD)],
            'photo' => $this->batch->addPhoto($batchId, self::FIELD),
            default => throw new LocalizedException(__('Unknown upload.')),
        };
    }

    /**
     * @throws LocalizedException when PHP did not receive the file whole
     */
    private function assertReceived(): void
    {
        /** @var Http $request */
        $request = $this->getRequest();
        $file = $request->getFiles(self::FIELD);
        $error = is_array($file) ? (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;

        if ($error === UPLOAD_ERR_OK) {
            return;
        }

        // Over post_max_size PHP drops the whole request body: no file at all.
        $tooLarge = $error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE
            || ($error === UPLOAD_ERR_NO_FILE && (int) $request->getServer('CONTENT_LENGTH') > 0);

        if ($tooLarge) {
            throw new LocalizedException(__(
                'This file is larger than the server accepts (upload_max_filesize %1, post_max_size %2). Save it smaller and upload it again.',
                (string) ini_get('upload_max_filesize'),
                (string) ini_get('post_max_size')
            ));
        }

        throw new LocalizedException(match ($error) {
            UPLOAD_ERR_PARTIAL => __('The upload was interrupted. Upload the file again.'),
            UPLOAD_ERR_NO_FILE => __('No file was received.'),
            default => __('The server could not store the uploaded file (PHP upload error %1). Ask the server administrator to check the PHP upload settings.', $error),
        });
    }
}
