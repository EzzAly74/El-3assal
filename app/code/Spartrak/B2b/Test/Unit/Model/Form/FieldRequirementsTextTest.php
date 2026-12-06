<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Test\Unit\Model\Form;

use Magento\Framework\Locale\ResolverInterface;
use PHPUnit\Framework\TestCase;
use Spartrak\B2b\Model\Form\FieldRequirements;
use Spartrak\B2b\Model\Form\RegistrationField;
use Spartrak\B2b\Model\Form\Requirement;
use Spartrak\B2b\Model\Locale\BilingualLabel;
use Spartrak\B2b\Model\ResourceModel\ApplicationField as ApplicationFieldResource;
use Spartrak\B2b\Test\Unit\ApplicationFieldRows;

/**
 * A registration number as the admin set it in B2B › Application Fields
 * (client, 2026-12-03): its label and placeholder in the store's language,
 * its requirement per account type, and the admin's order.
 */
class FieldRequirementsTextTest extends TestCase
{
    /**
     * @param array<string, array<string, mixed>> $rows
     */
    private function requirements(array $rows, string $locale): FieldRequirements
    {
        $resource = $this->createMock(ApplicationFieldResource::class);
        $resource->expects(self::atMost(1))->method('rows')->willReturn($rows);

        $resolver = $this->createMock(ResolverInterface::class);
        $resolver->method('getLocale')->willReturn($locale);

        return new FieldRequirements($resource, new BilingualLabel($resolver));
    }

    public function testTheLabelFollowsTheStoreLanguage(): void
    {
        $rows = ApplicationFieldRows::from([
            'tax_card_label_ar' => 'رقم البطاقة الضريبية',
            'tax_card_label_en' => 'Tax card number',
        ]);

        self::assertSame('رقم البطاقة الضريبية', $this->requirements($rows, 'ar_EG')->label(RegistrationField::TAX_CARD));
        self::assertSame('Tax card number', $this->requirements($rows, 'en_US')->label(RegistrationField::TAX_CARD));
    }

    public function testAMissingLabelFallsBackToTheOtherLanguageThenTheBuiltInName(): void
    {
        $requirements = $this->requirements(
            ApplicationFieldRows::from(['commercial_register_label_ar' => 'رقم السجل']),
            'en_US'
        );

        self::assertSame('رقم السجل', $requirements->label(RegistrationField::COMMERCIAL_REGISTER));
        self::assertSame(
            (string) RegistrationField::label(RegistrationField::AUTHORIZATION_NUMBER),
            $requirements->label(RegistrationField::AUTHORIZATION_NUMBER)
        );
    }

    public function testThePlaceholderIsEmptyWhenTheAdminLeftItEmpty(): void
    {
        $requirements = $this->requirements(
            ApplicationFieldRows::from(['authorization_number_placeholder_en' => 'e.g. 77/2026']),
            'en_US'
        );

        self::assertSame('e.g. 77/2026', $requirements->placeholder(RegistrationField::AUTHORIZATION_NUMBER));
        self::assertSame('', $requirements->placeholder(RegistrationField::TAX_CARD));
    }

    public function testEachTypeHasItsOwnRequirementAndARetailTypeIsNeverAsked(): void
    {
        $requirements = $this->requirements(ApplicationFieldRows::from([
            'authorization_number_company' => Requirement::OPTIONAL,
            'authorization_number_distributor' => Requirement::REQUIRED,
        ]), 'ar_EG');

        self::assertSame(Requirement::OPTIONAL, $requirements->requirement(RegistrationField::AUTHORIZATION_NUMBER, 'company'));
        self::assertSame(Requirement::REQUIRED, $requirements->requirement(RegistrationField::AUTHORIZATION_NUMBER, 'distributor'));
        self::assertSame(Requirement::HIDDEN, $requirements->requirement(RegistrationField::AUTHORIZATION_NUMBER, 'retail'));
        self::assertSame(Requirement::HIDDEN, $requirements->requirement(RegistrationField::TAX_CARD, 'company'));
    }

    public function testTheShownFieldsFollowTheAdminsOrder(): void
    {
        $rows = ApplicationFieldRows::from([
            'commercial_register_company' => Requirement::REQUIRED,
            'tax_card_company' => Requirement::REQUIRED,
            'authorization_number_company' => Requirement::OPTIONAL,
        ]);
        // The table returns rows already in sort order; put the
        // authorization number first, as an admin would by giving it 1.
        $rows = [RegistrationField::AUTHORIZATION_NUMBER => $rows[RegistrationField::AUTHORIZATION_NUMBER]] + $rows;

        self::assertSame(
            [
                RegistrationField::AUTHORIZATION_NUMBER => Requirement::OPTIONAL,
                RegistrationField::COMMERCIAL_REGISTER => Requirement::REQUIRED,
                RegistrationField::TAX_CARD => Requirement::REQUIRED,
            ],
            $this->requirements($rows, 'ar_EG')->shownFields('company')
        );
    }

    public function testAFieldMissingFromTheTableIsNotAskedButKeepsItsPlace(): void
    {
        $requirements = $this->requirements([], 'ar_EG');

        self::assertSame(RegistrationField::all(), $requirements->fields());
        self::assertSame([], $requirements->shownFields('company'));
    }
}
