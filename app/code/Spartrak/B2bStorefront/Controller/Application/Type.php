<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Controller\Application;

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
 * POST /business/application/type — Step 1 for a SIGNED-IN shopper.
 *
 * Body: account_type (company | distributor), form_key.
 *
 * Opens a draft, or changes the type of the draft the shopper already has.
 * A guest's Step 1 has no request: the chosen type travels with Step 2's
 * account creation instead (Controller\Account\CreatePost).
 */
class Type extends AbstractApplicationAction implements HttpPostActionInterface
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
        $this->draft->start($customer, $this->postString('account_type'));

        return [];
    }
}
