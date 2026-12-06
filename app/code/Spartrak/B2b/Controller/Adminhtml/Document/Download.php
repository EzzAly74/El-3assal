<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Controller\Adminhtml\Document;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\ResultInterface;
use Spartrak\B2b\Model\Document\Storage;

/**
 * Streams an applicant's document to an admin allowed to read the B2B queue.
 *
 * The files live under var/, outside the web root (Model\Document\Storage),
 * so this ACL-checked action is the only way an admin reaches one. Sent as an
 * attachment with the content type that was sniffed at upload, never one
 * derived from the name.
 */
class Download extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_B2b::applications';

    public function __construct(
        Context $context,
        private readonly Storage $storage,
        private readonly FileFactory $fileFactory
    ) {
        parent::__construct($context);
    }

    /**
     * @return ResponseInterface|ResultInterface
     */
    public function execute()
    {
        $document = $this->storage->getById((int) $this->getRequest()->getParam('document_id'));

        if ($document === null || !$this->storage->fileExists($document)) {
            $this->messageManager->addErrorMessage(__('The file could not be found.'));

            return $this->resultRedirectFactory->create()->setRefererOrBaseUrl();
        }

        return $this->fileFactory->create(
            $document->getOriginalName(),
            ['type' => 'filename', 'value' => $document->getFilePath()],
            DirectoryList::VAR_DIR,
            $document->getMimeType()
        );
    }
}
