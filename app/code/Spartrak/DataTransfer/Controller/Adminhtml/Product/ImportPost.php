<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Controller\Adminhtml\Product;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Spartrak\DataTransfer\Model\Photo\UploadBatch;
use Spartrak\DataTransfer\Model\Product\Importer;

/**
 * Apply: imports the admin's upload batch (sheet, photos, or both) through
 * Model\Product\Importer, then reports in the admin's message area.
 *
 * Every check runs again here, not trusted from the preview: the catalogue
 * may have changed since, and a crafted request could skip the preview. A
 * batch that went in is deleted; one that did not stays, so the admin can
 * fix the sheet or a photo and apply again without uploading everything
 * twice (cron removes it after a day either way). Form key and admin URL key
 * are checked by the backend action itself.
 */
class ImportPost extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_DataTransfer::product_excel';

    /** Enough to show the problem; the rest are the same problem repeated. */
    private const MAX_ERRORS_SHOWN = 50;

    public function __construct(
        Context $context,
        private readonly Importer $importer,
        private readonly UploadBatch $batch,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $redirect = $this->resultRedirectFactory->create()->setPath('*/*/import');
        $batchId = (string) $this->getRequest()->getParam('batch');

        try {
            $outcome = $this->importer->import($batchId);
            $this->report($outcome);

            if ($outcome['imported']) {
                $this->batch->discard($batchId);
            }
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->logger->critical('Excel import failed.', ['exception' => $e]);
            $this->messageManager->addErrorMessage(__('The import could not be completed. The details are in the system log.'));
        }

        return $redirect;
    }

    /**
     * @param array{imported: bool, rows: int, unchanged: int, created: int, updated: int, errors: array<int, string>} $outcome
     */
    private function report(array $outcome): void
    {
        if ($outcome['errors'] === [] && $outcome['created'] === 0 && $outcome['updated'] === 0) {
            $this->messageManager->addNoticeMessage(__(
                'Nothing to import: all %1 rows already match the catalogue.',
                $outcome['rows']
            ));

            return;
        }

        if ($outcome['errors'] === []) {
            $this->messageManager->addSuccessMessage(__(
                'Import complete: %1 rows read, %2 unchanged and skipped, %3 products updated, %4 products created.',
                $outcome['rows'],
                $outcome['unchanged'],
                $outcome['updated'],
                $outcome['created']
            ));

            return;
        }

        if ($outcome['imported']) {
            // Validation passed and Magento's import ran, but reported
            // problems while writing. Say so plainly: some rows may be in.
            $this->messageManager->addWarningMessage(__(
                'The import ran (%1 updated, %2 created) but reported the problems below. Check those rows.',
                $outcome['updated'],
                $outcome['created']
            ));
        } else {
            $this->messageManager->addErrorMessage(
                __('Nothing was imported. Fix the rows below in the sheet and upload it again.')
            );
        }

        foreach (array_slice($outcome['errors'], 0, self::MAX_ERRORS_SHOWN) as $error) {
            $this->messageManager->addErrorMessage($error);
        }

        $hidden = count($outcome['errors']) - self::MAX_ERRORS_SHOWN;

        if ($hidden > 0) {
            $this->messageManager->addNoticeMessage(__('…and %1 more problems.', $hidden));
        }
    }
}
