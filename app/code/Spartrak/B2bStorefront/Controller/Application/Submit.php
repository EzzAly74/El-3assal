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
use Spartrak\B2bStorefront\Model\ApplicationState;

/**
 * POST /business/application/submit — Step 4 "إرسال الطلب".
 *
 * Body: terms_accepted (1), form_key. Draft → pending, after
 * Spartrak_B2b re-checks details, required documents and the terms.
 *
 * Answers with the received page's URL rather than rendering it here: that
 * page is server-rendered from the saved record, so a refresh shows the
 * same thing and a submit never has to be repeated to see it.
 */
class Submit extends AbstractApplicationAction implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        CustomerSession $customerSession,
        CustomerRepositoryInterface $customerRepository,
        LoggerInterface $logger,
        private readonly Draft $draft,
        private readonly ApplicationState $applicationState
    ) {
        parent::__construct($context, $jsonFactory, $customerSession, $customerRepository, $logger);
    }

    /**
     * @inheritDoc
     */
    protected function handle(CustomerInterface $customer): array
    {
        $saved = $this->draft->submit($customer, $this->postString('terms_accepted') === '1');

        // The header's Join button disappears from the next page on.
        $this->applicationState->remember($saved);

        return ['redirect' => $this->_url->getUrl('business/join/received', ['_secure' => true])];
    }
}
