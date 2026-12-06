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
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\Application\Cancellation;
use Spartrak\B2b\Model\Application\History;
use Spartrak\B2b\Model\Application\ReviewFlags;
use Spartrak\B2b\Model\ApplicationStatus;
use Spartrak\B2b\Model\Customer\AccountReader;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\B2b\Model\Document;
use Spartrak\B2b\Model\Document\Storage;
use Spartrak\B2b\Test\Unit\RealCustomer;

class CancellationTest extends TestCase
{
    use RealCustomer;

    public function testOnlyAnApprovedAccountCanBeCancelled(): void
    {
        $repository = $this->createMock(CustomerRepositoryInterface::class);
        $repository->expects(self::never())->method('save');

        $events = [];
        $cancellation = $this->cancellation($repository, $this->createMock(Storage::class), $events);

        $this->expectException(LocalizedException::class);

        $cancellation->cancel($this->realCustomer(7, [
            Attributes::ACCOUNT_TYPE => AccountType::COMPANY,
            Attributes::STATUS => ApplicationStatus::PENDING,
        ]));
    }

    /**
     * Every application attribute is CARRIED as an empty string on the save
     * (so DeriveCustomerGroup sees the type was cleared), the files go after
     * the save, and the two events bracket the change.
     */
    public function testCancellingClearsTheApplicationAndItsFiles(): void
    {
        $saved = null;
        $repository = $this->createMock(CustomerRepositoryInterface::class);
        $repository->expects(self::once())->method('save')->willReturnCallback(
            static function (CustomerInterface $customer) use (&$saved): CustomerInterface {
                $saved = $customer;

                return $customer;
            }
        );

        $document = $this->getMockBuilder(Document::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $storage = $this->createMock(Storage::class);
        $storage->method('forCustomer')->with(7)->willReturn([$document]);
        $storage->expects(self::once())->method('delete')->with($document);
        $storage->expects(self::once())->method('removeCustomerDirectory')->with(7);

        $events = [];
        $cancellation = $this->cancellation($repository, $storage, $events);

        $cancellation->cancel($this->realCustomer(7, [
            Attributes::ACCOUNT_TYPE => AccountType::DISTRIBUTOR,
            Attributes::STATUS => ApplicationStatus::APPROVED,
            Attributes::COMPANY_NAME => 'شركة النصر',
            Attributes::TAX_ID => '543218760',
        ]));

        self::assertInstanceOf(CustomerInterface::class, $saved);
        foreach (Attributes::application() as $code) {
            $attribute = $saved->getCustomAttribute($code);
            self::assertNotNull($attribute, $code . ' must be carried on the save');
            self::assertSame('', $attribute->getValue(), $code . ' must be emptied');
        }

        self::assertSame(['spartrak_b2b_account_cancel_before', 'spartrak_b2b_account_cancelled'], $events);
    }

    /**
     * @param array<int, string> $events collects the dispatched event names
     */
    private function cancellation(CustomerRepositoryInterface $repository, Storage $storage, array &$events): Cancellation
    {
        $eventManager = $this->createMock(ManagerInterface::class);
        $eventManager->method('dispatch')->willReturnCallback(
            static function (string $name) use (&$events): void {
                $events[] = $name;
            }
        );

        return new Cancellation(
            $repository,
            new AccountReader(),
            $storage,
            $this->createMock(History::class),
            $this->createMock(ReviewFlags::class),
            $eventManager,
            $this->createMock(LoggerInterface::class)
        );
    }
}
