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
use Spartrak\B2b\Model\Application\DetailsValidator;
use Spartrak\B2b\Model\Application\Draft;
use Spartrak\B2b\Model\Form\RegistrationField;
use Spartrak\B2bStorefront\Controller\AbstractApplicationAction;
use Spartrak\B2bStorefront\Model\AccountEmail;

/**
 * POST /business/application/details — Step 3 "بيانات النشاط".
 *
 * Body: company_name, governorate, address, business_email, and whichever
 * registration-number fields the admin enabled for the account type;
 * form_key. Every rule is Spartrak_B2b's DetailsValidator: a failing request
 * answers with `errors` naming every failing field at once.
 */
class Details extends AbstractApplicationAction implements HttpPostActionInterface
{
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

    /**
     * @inheritDoc
     */
    protected function handle(CustomerInterface $customer): array
    {
        $fields = array_merge(
            [
                DetailsValidator::COMPANY_NAME,
                DetailsValidator::GOVERNORATE,
                DetailsValidator::ADDRESS,
                DetailsValidator::BUSINESS_EMAIL,
            ],
            RegistrationField::all()
        );

        $input = [];

        foreach ($fields as $field) {
            $input[$field] = $this->postString($field);
        }

        // A phone-created account takes the business email as its own, in the
        // same save (Model\AccountEmail).
        $this->accountEmail->adopt($customer, $input[DetailsValidator::BUSINESS_EMAIL]);
        $this->draft->saveDetails($customer, $input);

        return [];
    }
}
