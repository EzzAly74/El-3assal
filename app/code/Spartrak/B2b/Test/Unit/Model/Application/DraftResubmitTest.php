<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Test\Unit\Model\Application;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Framework\Validator\EmailAddress;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Spartrak\B2b\Exception\ApplicationValidationException;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\Application\DetailsValidator;
use Spartrak\B2b\Model\Application\Draft;
use Spartrak\B2b\Model\Application\History;
use Spartrak\B2b\Model\Application\ReviewFlags;
use Spartrak\B2b\Model\ApplicationStatus;
use Spartrak\B2b\Model\Config;
use Spartrak\B2b\Model\Customer\AccountReader;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\B2b\Model\Document;
use Spartrak\B2b\Model\Document\Storage;
use Spartrak\B2b\Model\DocumentType;
use Spartrak\B2b\Model\DocumentTypeRepository;
use Spartrak\B2b\Model\Form\FieldRequirements;
use Spartrak\B2b\Model\Locale\BilingualLabel;
use Magento\Framework\Locale\ResolverInterface;
use Spartrak\B2b\Model\Form\Requirement;
use Spartrak\B2b\Model\ResourceModel\ApplicationField as ApplicationFieldResource;
use Spartrak\B2b\Test\Unit\ApplicationFieldRows;
use Spartrak\B2b\Test\Unit\RealCustomer;
use Spartrak\CustomerAddress\Model\GovernorateOptions;

/**
 * "أعد إرسال الطلب": rejected → pending, with every failure at once.
 */
class DraftResubmitTest extends TestCase
{
    use RealCustomer;

    private CustomerRepositoryInterface&MockObject $repository;

    private Storage&MockObject $storage;

    private ReviewFlags&MockObject $reviewFlags;

    private History&MockObject $history;

    private Draft $draft;

    protected function setUp(): void
    {
        $config = [
            'commercial_register_company' => Requirement::REQUIRED,
            'tax_card_company' => Requirement::REQUIRED,
            'authorization_number_company' => Requirement::HIDDEN,
        ];
        $fields = $this->createMock(ApplicationFieldResource::class);
        $fields->method('rows')->willReturn(ApplicationFieldRows::from($config));

        $governorates = $this->createMock(GovernorateOptions::class);
        $governorates->method('toOptionArray')->willReturn([['value' => '1100', 'label' => 'الشرقية']]);

        $taxCard = $this->createMock(DocumentType::class);
        $taxCard->method('requirementFor')->willReturn(Requirement::REQUIRED);
        $documentTypes = $this->createMock(DocumentTypeRepository::class);
        $documentTypes->method('shownFor')->willReturn(['tax_card' => $taxCard]);

        $this->repository = $this->createMock(CustomerRepositoryInterface::class);
        $this->storage = $this->createMock(Storage::class);
        $this->reviewFlags = $this->createMock(ReviewFlags::class);
        $this->history = $this->createMock(History::class);

        $clock = $this->createMock(DateTime::class);
        $clock->method('gmtDate')->willReturn('2026-11-26 10:00:00');

        $this->draft = new Draft(
            $this->repository,
            new AccountReader(),
            new DetailsValidator(new FieldRequirements($fields, new BilingualLabel($this->createMock(ResolverInterface::class))), $governorates, new EmailAddress(), new AccountReader()),
            $documentTypes,
            $this->storage,
            $this->createMock(Config::class),
            $this->createMock(StoreManagerInterface::class),
            $clock,
            $this->createMock(ManagerInterface::class),
            $this->history,
            $this->reviewFlags
        );
    }

    public function testAPendingApplicationCannotBeResubmitted(): void
    {
        $this->repository->expects(self::never())->method('save');
        $this->expectException(LocalizedException::class);

        $this->draft->resubmit($this->applicant(ApplicationStatus::PENDING), $this->validInput());
    }

    public function testDetailAndDocumentFailuresComeBackTogether(): void
    {
        $this->storage->method('documentsFor')->willReturn([]);
        $this->repository->expects(self::never())->method('save');

        try {
            $this->draft->resubmit(
                $this->applicant(ApplicationStatus::REJECTED),
                ['tax_card' => '12'] + $this->validInput()
            );
            self::fail('Expected a validation failure.');
        } catch (ApplicationValidationException $e) {
            self::assertArrayHasKey('tax_card', $e->getErrors());
            self::assertArrayHasKey('document:tax_card', $e->getErrors());
        }
    }

    public function testACorrectedApplicationIsPendingAgainAndItsFlagsAreAnswered(): void
    {
        $document = $this->getMockBuilder(Document::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $this->storage->method('documentsFor')->willReturn(['tax_card' => $document]);

        $saved = null;
        $this->repository->expects(self::once())->method('save')->willReturnCallback(
            static function (CustomerInterface $customer) use (&$saved): CustomerInterface {
                $saved = $customer;

                return $customer;
            }
        );
        $this->reviewFlags->expects(self::once())->method('clear')->with(7);
        $this->history->expects(self::once())->method('record')->with(7, History::RESUBMITTED);

        $this->draft->resubmit($this->applicant(ApplicationStatus::REJECTED), $this->validInput());

        self::assertSame(ApplicationStatus::PENDING, $saved->getCustomAttribute(Attributes::STATUS)->getValue());
        self::assertSame('543218760', $saved->getCustomAttribute(Attributes::TAX_ID)->getValue());
    }

    private function applicant(string $status): CustomerInterface
    {
        return $this->realCustomer(7, [
            Attributes::ACCOUNT_TYPE => AccountType::COMPANY,
            Attributes::STATUS => $status,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function validInput(): array
    {
        return [
            'company_name' => 'شركة العسال للتجارة',
            'commercial_register' => '184523',
            'tax_card' => '543218760',
            'governorate' => '1100',
            'address' => '12 شارع الجلاء، الزقازيق',
            'business_email' => 'purchasing@elnasr.com',
        ];
    }
}
