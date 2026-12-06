<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Setup\Patch\Data;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Model\ResourceModel\Customer\CollectionFactory;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\B2bStorefront\Model\AccountEmail;

/**
 * Applies Model\AccountEmail to the business accounts created before it
 * existed: a phone-created account that already filled in its business email
 * gets that address instead of `phone-…@phone.sparetrak.invalid`.
 *
 * Same rule as the storefront, through the same service: only a placeholder
 * is replaced, and an address another account already uses is left alone
 * (logged, not forced — the owner sees the field error the next time they
 * edit the application).
 *
 * One collection query narrowed to customers that HAVE a business email, then
 * one repository save per account that actually changes, so the customer
 * grid, the save events and the email-uniqueness check all behave as for any
 * other customer save.
 */
class AdoptBusinessEmails implements DataPatchInterface
{
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AccountEmail $accountEmail,
        private readonly LoggerInterface $logger
    ) {
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }

    public function apply(): self
    {
        $collection = $this->collectionFactory->create();
        $collection->addAttributeToSelect(Attributes::BUSINESS_EMAIL);
        $collection->addAttributeToFilter(Attributes::BUSINESS_EMAIL, ['notnull' => true]);

        foreach ($collection->getAllIds() as $customerId) {
            try {
                $customer = $this->customerRepository->getById((int) $customerId);
                $before = (string) $customer->getEmail();
                $attribute = $customer->getCustomAttribute(Attributes::BUSINESS_EMAIL);

                $this->accountEmail->adopt($customer, (string) ($attribute?->getValue() ?? ''));

                if ((string) $customer->getEmail() !== $before) {
                    $this->customerRepository->save($customer);
                }
            } catch (\Exception $e) {
                $this->logger->warning(
                    'Spartrak_B2bStorefront: business email not adopted for customer ' . $customerId,
                    ['exception' => $e]
                );
            }
        }

        return $this;
    }
}
