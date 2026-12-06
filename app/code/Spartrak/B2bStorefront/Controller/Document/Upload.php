<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Controller\Document;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\Application\Draft;
use Spartrak\B2bStorefront\Controller\AbstractApplicationAction;
use Spartrak\B2bStorefront\Model\DocumentPresenter;

/**
 * POST /business/document/upload — one Step 4 slot (multipart).
 *
 * Body: type_code, the file under `document`, form_key. Answers with the
 * chip the slot should now show. Whether the file is acceptable (type sniffed
 * from its bytes, size from config) is Spartrak_B2b's Storage to decide; this
 * endpoint only passes the request through.
 */
class Upload extends AbstractApplicationAction implements HttpPostActionInterface
{
    public const FILE_FIELD = 'document';

    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        CustomerSession $customerSession,
        CustomerRepositoryInterface $customerRepository,
        LoggerInterface $logger,
        private readonly Draft $draft,
        private readonly DocumentPresenter $documentPresenter
    ) {
        parent::__construct($context, $jsonFactory, $customerSession, $customerRepository, $logger);
    }

    /**
     * @inheritDoc
     */
    protected function handle(CustomerInterface $customer): array
    {
        $document = $this->draft->uploadDocument($customer, $this->postString('type_code'), self::FILE_FIELD);

        return ['document' => $this->documentPresenter->present($document)];
    }
}
