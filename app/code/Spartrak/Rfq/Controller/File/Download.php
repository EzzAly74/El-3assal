<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Controller\File;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Spartrak\Rfq\Controller\AbstractAction;
use Spartrak\Rfq\Model\Access;
use Spartrak\Rfq\Model\File\Storage;
use Spartrak\Rfq\Model\RequestRepository;
use Spartrak\Rfq\Model\ResourceModel\File as FileResource;
use Spartrak\Rfq\Model\Status;

/**
 * «تحميل» on the files card: the customer's own Excel, or the quotation PDF
 * once the quotation is priced. The file's request must be the signed-in
 * customer's; anything else is "not found". Sent as an attachment with the
 * content type sniffed at upload.
 */
class Download extends AbstractAction implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        Access $access,
        private readonly FileResource $fileResource,
        private readonly RequestRepository $repository,
        private readonly Storage $storage,
        private readonly FileFactory $fileFactory
    ) {
        parent::__construct($context, $access);
    }

    /**
     * @return ResponseInterface|ResultInterface
     */
    public function execute()
    {
        $refused = $this->refuse();

        if ($refused !== null) {
            return $refused;
        }

        $file = $this->fileResource->get((int) $this->getRequest()->getParam('id'));

        try {
            $request = $file === null
                ? null
                : $this->repository->getForCustomer((int) $file['request_id'], $this->customerId());
        } catch (NoSuchEntityException) {
            $request = null;
        }

        $hidden = $request !== null
            && $file['type'] === FileResource::TYPE_QUOTATION
            && $request->getStatus() === Status::IN_REVIEW;

        if ($file === null || $request === null || $hidden || !$this->storage->exists($file)) {
            $this->messageManager->addErrorMessage(__('The file could not be found.'));

            return $this->resultRedirectFactory->create()->setPath('rfq/quote');
        }

        return $this->fileFactory->create(
            (string) $file['original_name'],
            ['type' => 'filename', 'value' => (string) $file['file_path']],
            DirectoryList::VAR_DIR,
            (string) $file['mime_type']
        );
    }
}
