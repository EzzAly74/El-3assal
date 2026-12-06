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

/**
 * POST /business/document/remove — the chip's X. Body: document_id, form_key.
 * Ownership is checked in Spartrak_B2b's Draft::removeDocument().
 */
class Remove extends AbstractApplicationAction implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        CustomerSession $customerSession,
        CustomerRepositoryInterface $customerRepository,
        LoggerInterface $logger,
        private readonly Draft $draft
    ) {
        parent::__construct($context, $jsonFactory, $customerSession, $customerRepository, $logger);
    }

    /**
     * @inheritDoc
     */
    protected function handle(CustomerInterface $customer): array
    {
        $this->draft->removeDocument($customer, (int) $this->postString('document_id'));

        return [];
    }
}
