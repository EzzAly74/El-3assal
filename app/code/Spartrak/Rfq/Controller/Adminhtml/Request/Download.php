<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Controller\Adminhtml\Request;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\ResultInterface;
use Spartrak\Rfq\Model\File\Storage;
use Spartrak\Rfq\Model\ResourceModel\File as FileResource;

/**
 * Streams a request's file (the customer's Excel, the quotation PDF) to an
 * admin who may read quotations. The files are under var/, so this is the
 * only way to them; sent as an attachment with the type sniffed at upload.
 */
class Download extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_Rfq::requests';

    public function __construct(
        Context $context,
        private readonly FileResource $fileResource,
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
        $file = $this->fileResource->get((int) $this->getRequest()->getParam('file_id'));

        if ($file === null || !$this->storage->exists($file)) {
            $this->messageManager->addErrorMessage(__('The file could not be found.'));

            return $this->resultRedirectFactory->create()->setRefererOrBaseUrl();
        }

        return $this->fileFactory->create(
            (string) $file['original_name'],
            ['type' => 'filename', 'value' => (string) $file['file_path']],
            DirectoryList::VAR_DIR,
            (string) $file['mime_type']
        );
    }
}
