<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Application;

use Magento\Customer\Api\Data\CustomerInterface;
use Spartrak\B2b\Model\Customer\AccountReader;
use Spartrak\B2b\Model\Form\FieldRequirements;
use Spartrak\CustomerAddress\Model\GovernorateOptions;

/**
 * A submitted application as label/value rows, in the order Figma's details
 * table draws them (1598:80403 "بيانات الطلب"): business name, the
 * registration numbers, governorate, address, business email.
 *
 * One definition for the two readers — the customer's own account page and
 * the admin review page — so the admin reviews exactly the rows the customer
 * sees. The account type row is not here: both pages print it elsewhere (the
 * storefront as the first table row, the admin in the page header).
 *
 * Only the registration numbers configured as SHOWN for the type are listed,
 * and an optional one left empty is omitted rather than printed blank.
 * "اسم المسؤول" is not a row: the account's own name is the contact (client
 * decision, 2026-12-02).
 */
class Summary
{
    public function __construct(
        private readonly AccountReader $accountReader,
        private readonly DetailsValidator $detailsValidator,
        private readonly FieldRequirements $fieldRequirements,
        private readonly GovernorateOptions $governorateOptions
    ) {
    }

    /**
     * @return array<int, array{field: string, label: string, value: string}>
     */
    public function rows(CustomerInterface $customer): array
    {
        $accountType = (string) $this->accountReader->accountType($customer);
        $websiteId = $customer->getWebsiteId() === null ? null : (int) $customer->getWebsiteId();
        $stored = $this->detailsValidator->storedInput($customer);

        $rows = [$this->row(DetailsValidator::COMPANY_NAME, (string) __('Company / business name'), $stored)];

        foreach (array_keys($this->fieldRequirements->shownFields($accountType, $websiteId)) as $field) {
            if (($stored[$field] ?? '') !== '') {
                $rows[] = $this->row($field, $this->fieldRequirements->label($field, $accountType, $websiteId), $stored);
            }
        }

        $rows[] = [
            'field' => DetailsValidator::GOVERNORATE,
            'label' => (string) __('Governorate'),
            'value' => $this->governorateName($stored[DetailsValidator::GOVERNORATE] ?? ''),
        ];
        $rows[] = $this->row(DetailsValidator::ADDRESS, (string) __('Address'), $stored);
        $rows[] = $this->row(DetailsValidator::BUSINESS_EMAIL, (string) __('Business email'), $stored);

        return $rows;
    }

    /**
     * @param array<string, string> $stored
     * @return array{field: string, label: string, value: string}
     */
    private function row(string $field, string $label, array $stored): array
    {
        return ['field' => $field, 'label' => $label, 'value' => $stored[$field] ?? ''];
    }

    private function governorateName(string $regionId): string
    {
        foreach ($this->governorateOptions->toOptionArray() as $option) {
            if ($option['value'] === $regionId) {
                return (string) $option['label'];
            }
        }

        return '';
    }
}
