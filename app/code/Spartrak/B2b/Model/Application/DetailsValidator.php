<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Application;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Validator\EmailAddress;
use Spartrak\B2b\Exception\ApplicationValidationException;
use Spartrak\B2b\Model\Customer\AccountReader;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\B2b\Model\Form\Digits;
use Spartrak\B2b\Model\Form\FieldRequirements;
use Spartrak\B2b\Model\Form\RegistrationField;
use Spartrak\B2b\Model\Form\Requirement;
use Spartrak\CustomerAddress\Model\GovernorateOptions;

/**
 * Step 3 "بيانات النشاط" — the one definition of what a valid set of business
 * details is, used when the step is saved AND again at submit.
 *
 * The second use matters: the admin can make a field required AFTER a draft
 * saved Step 3 without it, and the draft must not then submit incomplete.
 *
 * FIELDS (Figma 1618:51607, less the contact person the client removed on
 * 2026-12-02 — the account's own first and last name is the contact):
 *
 *   company_name          always required
 *   <registration fields> per account type, from FieldRequirements (rule 1)
 *   governorate           always required; a region id of the store's country
 *   address               always required
 *   business_email        always required; where the decision is emailed
 */
class DetailsValidator
{
    public const COMPANY_NAME = 'company_name';

    public const GOVERNORATE = 'governorate';

    public const ADDRESS = 'address';

    public const BUSINESS_EMAIL = 'business_email';

    /** Fixed field => customer attribute. Registration fields come from RegistrationField. */
    private const FIXED = [
        self::COMPANY_NAME => Attributes::COMPANY_NAME,
        self::GOVERNORATE => Attributes::GOVERNORATE,
        self::ADDRESS => Attributes::ADDRESS,
        self::BUSINESS_EMAIL => Attributes::BUSINESS_EMAIL,
    ];

    private const MAX_TEXT = 255;

    public function __construct(
        private readonly FieldRequirements $fieldRequirements,
        private readonly GovernorateOptions $governorateOptions,
        private readonly EmailAddress $emailValidator,
        private readonly AccountReader $accountReader
    ) {
    }

    /**
     * Validate posted Step 3 values for an account type.
     *
     * @param array<string, mixed> $input form field => raw value
     *
     * @return array<string, string> customer attribute => normalised value,
     *                               including '' for a shown-but-empty
     *                               optional field and for fields the type is
     *                               not asked (so a value left over from the
     *                               other account type is cleared)
     *
     * @throws ApplicationValidationException listing every failing field
     */
    public function validate(string $accountType, array $input, ?int $websiteId = null): array
    {
        $errors = [];
        $values = [];

        $company = $this->text($input[self::COMPANY_NAME] ?? null, 128);
        if ($company === '') {
            $errors[self::COMPANY_NAME] = __('Please enter the company or business name.');
        }
        $values[Attributes::COMPANY_NAME] = $company;

        foreach (RegistrationField::all() as $field) {
            $attribute = RegistrationField::attribute($field);
            $requirement = $this->fieldRequirements->requirement($field, $accountType, $websiteId);

            if (!Requirement::isShown($requirement)) {
                $values[$attribute] = '';
                continue;
            }

            $value = Digits::toAscii($this->text($input[$field] ?? null, 64));
            $value = RegistrationField::isNumeric($field) ? (string) preg_replace('/\s+/', '', $value) : $value;

            if ($value === '') {
                if ($requirement === Requirement::REQUIRED) {
                    $errors[$field] = __('Please enter the %1.', $this->fieldRequirements->label($field, $accountType, $websiteId));
                }
            } elseif (!RegistrationField::isValidValue($field, $value)) {
                $errors[$field] = RegistrationField::formatError($field);
            }

            $values[$attribute] = $value;
        }

        $governorate = Digits::toAscii($this->text($input[self::GOVERNORATE] ?? null, 10));
        if ($governorate === '' || !$this->isKnownGovernorate($governorate)) {
            $errors[self::GOVERNORATE] = __('Please choose your governorate.');
        }
        $values[Attributes::GOVERNORATE] = $governorate;

        $address = $this->text($input[self::ADDRESS] ?? null, self::MAX_TEXT);
        if ($address === '') {
            $errors[self::ADDRESS] = __('Please enter the business address.');
        }
        $values[Attributes::ADDRESS] = $address;

        $email = strtolower($this->text($input[self::BUSINESS_EMAIL] ?? null, self::MAX_TEXT));
        if ($email === '' || !$this->emailValidator->isValid($email)) {
            // Figma's own copy: "اكتب إيميل صحيح، مثال: name@company.com".
            $errors[self::BUSINESS_EMAIL] = __('Please enter a valid email, e.g. name@company.com.');
        }
        $values[Attributes::BUSINESS_EMAIL] = $email;

        if ($errors !== []) {
            throw new ApplicationValidationException($errors);
        }

        return $values;
    }

    /**
     * Re-validate what is already stored on the customer, as a submit check.
     *
     * @throws ApplicationValidationException
     */
    public function assertStoredComplete(CustomerInterface $customer, ?int $websiteId = null): void
    {
        $accountType = (string) $this->accountReader->accountType($customer);
        $this->validate($accountType, $this->storedInput($customer), $websiteId);
    }

    public function isStoredComplete(CustomerInterface $customer, ?int $websiteId = null): bool
    {
        try {
            $this->assertStoredComplete($customer, $websiteId);
        } catch (ApplicationValidationException) {
            return false;
        }

        return true;
    }

    /**
     * The customer's stored details keyed by FORM field — what Step 3
     * pre-fills from when a draft resumes.
     *
     * @return array<string, string>
     */
    public function storedInput(CustomerInterface $customer): array
    {
        $input = [];

        foreach (self::FIXED as $field => $attribute) {
            $input[$field] = (string) $this->accountReader->value($customer, $attribute);
        }

        foreach (RegistrationField::all() as $field) {
            $input[$field] = (string) $this->accountReader->value($customer, RegistrationField::attribute($field));
        }

        return $input;
    }

    private function isKnownGovernorate(string $regionId): bool
    {
        foreach ($this->governorateOptions->toOptionArray() as $option) {
            if ($option['value'] === $regionId) {
                return true;
            }
        }

        return false;
    }

    /**
     * A scalar POST value as trimmed, whitespace-collapsed text. Arrays (a
     * `field[]=x` injection) become '' and fail as empty.
     */
    private function text(mixed $value, int $maxLength): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return mb_substr($text, 0, $maxLength);
    }
}
