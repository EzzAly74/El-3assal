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
use Spartrak\B2bStorefront\Model\AccountEmail;

/**
 * "أعد إرسال الطلب" on the rejected business account page (Figma 1598:81094).
 *
 * The details are posted with the button; the documents are already in their
 * slots (uploaded one by one through document/upload, as in the wizard).
 * Draft::resubmit() checks both and answers every failure at once, in the
 * same `errors` map the wizard's Step 3 and Step 4 use.
 */
class Resubmit extends AbstractApplicationAction implements HttpPostActionInterface
{
    /** The details form's fields, as Step 3 posts them. */
    private const FIELDS = [
        'company_name',
        'commercial_register',
        'tax_card',
        'authorization_number',
        'governorate',
        'address',
        'business_email',
    ];

    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        CustomerSession $customerSession,
        CustomerRepositoryInterface $customerRepository,
        LoggerInterface $logger,
        private readonly Draft $draft,
        private readonly AccountEmail $accountEmail
    ) {
        parent::__construct($context, $jsonFactory, $customerSession, $customerRepository, $logger);
    }

    protected function handle(CustomerInterface $customer): array
    {
        $input = [];

        foreach (self::FIELDS as $field) {
            $input[$field] = $this->postString($field);
        }

        $this->accountEmail->adopt($customer, $input['business_email']);
        $this->draft->resubmit($customer, $input);

        return ['redirect' => $this->_url->getUrl('business/account', ['_secure' => true])];
    }
}
