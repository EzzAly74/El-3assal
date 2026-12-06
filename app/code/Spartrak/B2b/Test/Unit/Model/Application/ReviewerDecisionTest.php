<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Test\Unit\Model\Application;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\TestCase;
use Spartrak\B2b\Model\Application\History;
use Spartrak\B2b\Model\Application\Notifier;
use Spartrak\B2b\Model\Application\Reviewer;
use Spartrak\B2b\Model\Application\ReviewFlags;
use Spartrak\B2b\Model\Customer\AccountReader;

/**
 * The two ways an admin turns an application down (client, 2026-12-03):
 * "Request changes" carries notes and no reason box; "Reject" carries a
 * required reason. Both refuse before touching the customer.
 */
class ReviewerDecisionTest extends TestCase
{
    private function reviewer(CustomerRepositoryInterface $repository): Reviewer
    {
        return new Reviewer(
            $repository,
            new AccountReader(),
            $this->createMock(Notifier::class),
            $this->createMock(ManagerInterface::class),
            $this->createMock(DateTime::class),
            $this->createMock(History::class),
            $this->createMock(ReviewFlags::class)
        );
    }

    public function testRequestingChangesWithoutANoteIsRefused(): void
    {
        $repository = $this->createMock(CustomerRepositoryInterface::class);
        $repository->expects(self::never())->method('getById');

        $this->expectException(LocalizedException::class);

        $this->reviewer($repository)->reject(7, '', 1, ['tax_card' => '  '], ['commercial_register' => '']);
    }

    public function testRejectingWithoutAReasonIsRefused(): void
    {
        $repository = $this->createMock(CustomerRepositoryInterface::class);
        $repository->expects(self::never())->method('getById');

        $this->expectException(LocalizedException::class);

        $this->reviewer($repository)->decline(7, "  \n ", 1);
    }
}
