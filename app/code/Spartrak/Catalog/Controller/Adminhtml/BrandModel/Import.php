<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Controller\Adminhtml\BrandModel;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\MediaStorage\Model\File\UploaderFactory;
use Psr\Log\LoggerInterface;
use Spartrak\Catalog\Model\BrandModel\SheetImporter;

/**
 * Imports a brand -> model sheet (see SheetImporter for what it means).
 *
 * The upload goes through Magento's own uploader — .xlsx only, stored under
 * var/ (never pub/) with a random name — and is deleted once read, whatever
 * the outcome. POST only, so the form key is enforced.
 */
class Import extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_Catalog::brand_models';

    private const FIELD = 'links_file';

    private const DIRECTORY = 'spartrak_datatransfer/brand-models';

    /** Rows shown in the admin message before "and N more". */
    private const MAX_SHOWN_ERRORS = 30;

    public function __construct(
        Context $context,
        private readonly UploaderFactory $uploaderFactory,
        private readonly Filesystem $filesystem,
        private readonly SheetImporter $importer,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $redirect = $this->resultRedirectFactory->create()->setPath('*/*/');
        $var = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        $stored = null;

        try {
            $uploader = $this->uploaderFactory->create(['fileId' => self::FIELD]);
            $uploader->setAllowedExtensions(['xlsx']);
            $uploader->setAllowRenameFiles(false);
            $uploader->setFilesDispersion(false);

            $var->create(self::DIRECTORY);
            $result = $uploader->save(
                $var->getAbsolutePath(self::DIRECTORY),
                bin2hex(random_bytes(16)) . '.xlsx'
            );

            if (!is_array($result) || empty($result['file'])) {
                throw new LocalizedException(__('The file could not be uploaded.'));
            }

            $stored = self::DIRECTORY . '/' . basename((string) $result['file']);
            $outcome = $this->importer->import($var->getAbsolutePath($stored));

            if (!$outcome['applied']) {
                $errors = $outcome['errors'];
                $shown = array_slice($errors, 0, self::MAX_SHOWN_ERRORS);
                $this->messageManager->addErrorMessage(__('Nothing was imported. Fix these rows and upload the sheet again:'));

                foreach ($shown as $error) {
                    $this->messageManager->addErrorMessage($error);
                }

                if (count($errors) > count($shown)) {
                    $this->messageManager->addErrorMessage(__('... and %1 more.', count($errors) - count($shown)));
                }

                return $redirect;
            }

            $this->messageManager->addSuccessMessage(__(
                'Imported %1 brand/model links for %2 brands.',
                $outcome['pairs'],
                $outcome['brands']
            ));

            if ($outcome['created'] !== []) {
                $this->messageManager->addNoticeMessage(__(
                    'New models added to the Model attribute: %1',
                    implode(', ', $outcome['created'])
                ));
            }
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Exception $exception) {
            $this->logger->error('Spartrak_Catalog: brand/model import failed: ' . $exception->getMessage(), ['exception' => $exception]);
            $this->messageManager->addErrorMessage(__('The sheet could not be imported. Check that it is a valid .xlsx file.'));
        } finally {
            if ($stored !== null && $var->isExist($stored)) {
                $var->delete($stored);
            }
        }

        return $redirect;
    }
}
