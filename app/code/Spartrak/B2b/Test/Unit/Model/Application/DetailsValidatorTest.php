<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Test\Unit\Model\Application;

use Magento\Framework\Validator\EmailAddress;
use PHPUnit\Framework\TestCase;
use Spartrak\B2b\Exception\ApplicationValidationException;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\Application\DetailsValidator;
use Spartrak\B2b\Model\Customer\AccountReader;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\B2b\Model\Form\FieldRequirements;
use Spartrak\B2b\Model\Locale\BilingualLabel;
use Magento\Framework\Locale\ResolverInterface;
use Spartrak\B2b\Model\Form\Requirement;
use Spartrak\B2b\Model\ResourceModel\ApplicationField as ApplicationFieldResource;
use Spartrak\B2b\Test\Unit\ApplicationFieldRows;
use Spartrak\CustomerAddress\Model\GovernorateOptions;

/**
 * Step 3's rules, against the real FieldRequirements (B2B › Application
 * Fields stubbed at the table boundary), the real AccountReader and Magento's real email
 * validator. Only the governorate list — a database read — is stubbed.
 *
 * @covers \Spartrak\B2b\Model\Application\DetailsValidator
 */
class DetailsValidatorTest extends TestCase
{
    /** @var array<string, string> ApplicationFieldRows::from() settings */
    private array $config = [];

    private DetailsValidator $validator;

    protected function setUp(): void
    {
        $this->config = [
            'commercial_register_company' => Requirement::REQUIRED,
            'tax_card_company' => Requirement::REQUIRED,
            'authorization_number_company' => Requirement::HIDDEN,
            'commercial_register_distributor' => Requirement::OPTIONAL,
            'tax_card_distributor' => Requirement::REQUIRED,
            'authorization_number_distributor' => Requirement::OPTIONAL,
        ];

        $fields = $this->createMock(ApplicationFieldResource::class);
        $fields->method('rows')->willReturnCallback(fn (): array => ApplicationFieldRows::from($this->config));

        $governorates = $this->createMock(GovernorateOptions::class);
        $governorates->method('toOptionArray')->willReturn([
            ['value' => '1100', 'label' => 'الشرقية'],
            ['value' => '1101', 'label' => 'القاهرة'],
        ]);

        $this->validator = new DetailsValidator(
            new FieldRequirements($fields, new BilingualLabel($this->createMock(ResolverInterface::class))),
            $governorates,
            new EmailAddress(),
            new AccountReader()
        );
    }

    public function testAValidCompanyApplicationIsNormalised(): void
    {
        $values = $this->validator->validate(AccountType::COMPANY, $this->validCompanyInput());

        self::assertSame('شركة العسال للتجارة', $values[Attributes::COMPANY_NAME]);
        self::assertSame('543218760', $values[Attributes::TAX_ID]);
        self::assertSame('purchasing@elnasr.com', $values[Attributes::BUSINESS_EMAIL]);
        self::assertSame('1100', $values[Attributes::GOVERNORATE]);
    }

    /**
     * Figma fills numeric fields with Arabic-Indic digits — what an Arabic
     * keyboard types. They must validate and be stored as ASCII.
     */
    public function testArabicIndicDigitsAreAcceptedAndStoredAsAscii(): void
    {
        $input = $this->validCompanyInput();
        $input['tax_card'] = '٥٤٣٢١٨٧٦٠';
        $input['commercial_register'] = '١٨٤٥٢٣';

        $values = $this->validator->validate(AccountType::COMPANY, $input);

        self::assertSame('543218760', $values[Attributes::TAX_ID]);
        self::assertSame('184523', $values[Attributes::COMMERCIAL_REGISTER]);
    }

    /**
     * Figma's error frame (1618:52193) shows three fields failing together;
     * the shopper must learn all three from one response.
     */
    public function testEveryFailingFieldIsReportedAtOnce(): void
    {
        $input = $this->validCompanyInput();
        $input['company_name'] = '   ';
        $input['tax_card'] = '٥٤٣٢١٨';
        $input['business_email'] = 'purchasing@elnasr';

        try {
            $this->validator->validate(AccountType::COMPANY, $input);
            self::fail('Expected an ApplicationValidationException.');
        } catch (ApplicationValidationException $e) {
            self::assertSame(['company_name', 'tax_card', 'business_email'], array_keys($e->getErrors()));
        }
    }

    /**
     * Client rule 1: requirements are per account type. The same empty
     * commercial register fails a company and passes a distributor.
     */
    public function testRequirementFollowsTheAccountTypeConfiguration(): void
    {
        $input = $this->validCompanyInput();
        $input['commercial_register'] = '';

        $values = $this->validator->validate(AccountType::DISTRIBUTOR, $input);
        self::assertSame('', $values[Attributes::COMMERCIAL_REGISTER]);

        $this->expectException(ApplicationValidationException::class);
        $this->validator->validate(AccountType::COMPANY, $input);
    }

    /**
     * A field the type is not asked for is cleared, so a value left over
     * from the other account type is never stored as if it had been asked.
     */
    public function testAHiddenFieldIsClearedEvenWhenPosted(): void
    {
        $input = $this->validCompanyInput();
        $input['authorization_number'] = 'AUTH-77';

        $values = $this->validator->validate(AccountType::COMPANY, $input);

        self::assertSame('', $values[Attributes::AUTHORIZATION_NUMBER]);
    }

    public function testAGovernorateOutsideTheStoreListIsRefused(): void
    {
        $input = $this->validCompanyInput();
        $input['governorate'] = '9999';

        try {
            $this->validator->validate(AccountType::COMPANY, $input);
            self::fail('Expected an ApplicationValidationException.');
        } catch (ApplicationValidationException $e) {
            self::assertArrayHasKey('governorate', $e->getErrors());
        }
    }

    /**
     * `company_name[]=x` makes the POST value an array; it must fail as empty
     * rather than reach a string cast.
     */
    public function testAnArrayInjectedValueFailsAsEmpty(): void
    {
        $input = $this->validCompanyInput();
        $input['company_name'] = ['x'];

        try {
            $this->validator->validate(AccountType::COMPANY, $input);
            self::fail('Expected an ApplicationValidationException.');
        } catch (ApplicationValidationException $e) {
            self::assertSame(['company_name'], array_keys($e->getErrors()));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validCompanyInput(): array
    {
        return [
            'company_name' => '  شركة   العسال للتجارة ',
            'commercial_register' => '184523',
            'tax_card' => '543218760',
            'authorization_number' => '',
            'governorate' => '1100',
            'address' => '12 شارع الجلاء، الزقازيق',
            'business_email' => 'Purchasing@Elnasr.com',
        ];
    }
}
