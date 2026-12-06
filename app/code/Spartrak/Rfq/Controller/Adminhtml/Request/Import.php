<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Controller\Adminhtml\Request;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\MediaStorage\Model\File\UploaderFactory;
use Psr\Log\LoggerInterface;
use Spartrak\Rfq\Model\Admin\SheetImport;
use Spartrak\Rfq\Model\Config;
use Spartrak\Rfq\Model\File\Storage;
use Spartrak\Rfq\Model\File\UploadValidator;
use Spartrak\Rfq\Model\RequestRepository;
use Spartrak\Rfq\Model\ResourceModel\File as FileResource;
use Spartrak\Rfq\Model\Status;

/**
 * «Import parts from Excel» on the quotation edit page.
 *
 * Reads either a sheet the sales team uploads (`parts_sheet`) or the file the
 * customer sent with the request (`source=customer`), and answers with the
 * quotation lines priced for the requesting account (Model\Admin\SheetImport).
 * It saves NOTHING: the edit page puts the lines in its table, and the normal
 * «Save» runs every rule of Model\Admin\Pricing on them. An uploaded sheet is
 * read from PHP's temporary upload and never stored.
 *
 * Same ACL as pricing — importing is pricing. POST + admin form key (the
 * backend action's own check).
 */
class Import extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_Rfq::price';

    private const FILE_FIELD = 'parts_sheet';

    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly RequestRepository $repository,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly SheetImport $sheetImport,
        private readonly UploaderFactory $uploaderFactory,
        private readonly UploadValidator $validator,
        private readonly FileResource $fileResource,
        private readonly Storage $storage,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();

        try {
            $request = $this->repository->get((int) $this->getRequest()->getParam('id'));

            if (!in_array($request->getStatus(), [Status::IN_REVIEW, Status::READY], true)) {
                throw new LocalizedException(__('Only a request in review or a ready quotation can be priced.'));
            }

            $storeId = (int) $request->getData('store_id');
            $groupId = (int) $this->customerRepository->getById($request->getCustomerId())->getGroupId();

            $path = $this->getRequest()->getParam('source') === 'customer'
                ? $this->customerSheet((int) $request->getId())
                : $this->uploadedSheet($this->config->maxFileBytes($storeId));

            $imported = $this->sheetImport->import($path, $groupId, $storeId);

            return $result->setData(['success' => true] + $imported + [
                'message' => (string) __(
                    '%1 parts priced for this account, %2 without a catalogue price, %3 not in the catalogue, %4 rows skipped. Review the table, then save.',
                    $imported['counts']['priced'],
                    $imported['counts']['unpriced'],
                    $imported['counts']['unknown'],
                    $imported['counts']['skipped']
                ),
            ]);
        } catch (NoSuchEntityException) {
            $message = __('This quotation no longer exists.');
        } catch (LocalizedException $e) {
            $message = $e->getMessage();
        } catch (\Throwable $e) {
            $this->logger->critical($e);
            $message = __('The sheet could not be read. Check the error log.');
        }

        return $result->setHttpResponseCode(400)->setData(['success' => false, 'message' => (string) $message]);
    }

    /**
     * @throws LocalizedException
     */
    private function uploadedSheet(int $maxBytes): string
    {
        try {
            $uploader = $this->uploaderFactory->create(['fileId' => self::FILE_FIELD]);
        } catch (\Exception $e) {
            throw new LocalizedException(__('Choose an Excel (.xlsx) file to import.'), $e);
        }

        $extension = strtolower((string) $uploader->getFileExtension());
        $this->assertXlsx($extension);
        $this->validator->arm(UploadValidator::KIND_REQUEST, $extension, $maxBytes);
        $uploader->setAllowedExtensions(['xlsx']);
        $uploader->addValidateCallback('spartrak_rfq_sheet', $this->validator, 'validate');

        // Checks is_uploaded_file() and runs the size and content-type check.
        $file = $uploader->validateFile();

        return (string) $file['tmp_name'];
    }

    /**
     * @throws LocalizedException
     */
    private function customerSheet(int $requestId): string
    {
        $file = $this->fileResource->forRequest($requestId)[FileResource::TYPE_REQUEST] ?? null;

        if ($file === null || !$this->storage->exists($file)) {
            throw new LocalizedException(__('The customer\'s file is no longer available.'));
        }

        $this->assertXlsx(strtolower(pathinfo((string) $file['file_path'], PATHINFO_EXTENSION)));

        return $this->storage->absolutePath($file);
    }

    /**
     * @throws LocalizedException
     */
    private function assertXlsx(string $extension): void
    {
        if ($extension !== 'xlsx') {
            throw new LocalizedException(__(
                'Only .xlsx sheets can be imported. Open the file in Excel and save it as "Excel Workbook (.xlsx)", then import it.'
            ));
        }
    }
}
