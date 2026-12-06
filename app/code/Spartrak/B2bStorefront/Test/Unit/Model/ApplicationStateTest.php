<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Test\Unit\Model;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Model\Session as CustomerSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\Customer\AccountReader;
use Spartrak\B2b\Model\Group\ManagedGroups;
use Spartrak\B2bStorefront\Model\ApplicationState;

/**
 * The header's Join button is for shoppers who have not joined: a business
 * account must never see it, whether or not it came through the wizard.
 */
class ApplicationStateTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $sessionData = [];

    private int $groupId = 0;

    /** @var array<int, string> */
    private array $groupCodes = [];

    private int $codeLookups = 0;

    private function state(bool $loggedIn = true, bool $submitted = false): ApplicationState
    {
        $session = $this->getMockBuilder(CustomerSession::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isLoggedIn', 'getCustomerGroupId', 'getData'])
            ->addMethods(['setData'])
            ->getMock();
        $session->method('isLoggedIn')->willReturn($loggedIn);
        $session->method('getCustomerGroupId')->willReturnCallback(fn () => $this->groupId);
        $session->method('getData')->willReturnCallback(fn ($key = '') => $this->sessionData[$key] ?? null);
        $session->method('setData')->willReturnCallback(function ($key, $value = null) use ($session) {
            $this->sessionData[$key] = $value;

            return $session;
        });

        // The application flag, already cached for the session.
        $this->sessionData['spartrak_b2b_application_submitted'] = $submitted ? 1 : 0;

        $groups = $this->createMock(ManagedGroups::class);
        $groups->method('codeOf')->willReturnCallback(function (int $id) {
            $this->codeLookups++;

            return $this->groupCodes[$id] ?? null;
        });

        return new ApplicationState(
            $session,
            $this->createMock(CustomerRepositoryInterface::class),
            $this->createMock(AccountReader::class),
            $groups,
            $this->createMock(LoggerInterface::class)
        );
    }

    protected function setUp(): void
    {
        $this->groupCodes = [1 => 'General', 4 => 'B2B Company', 7 => 'B2B Distributor-gold'];
    }

    public function testAGuestHasNotJoined(): void
    {
        $this->groupId = 0;

        self::assertFalse($this->state(false)->hasJoined());
        self::assertSame(0, $this->codeLookups);
    }

    public function testARetailShopperHasNotJoined(): void
    {
        $this->groupId = 1;

        self::assertFalse($this->state()->hasJoined());
    }

    public function testASubmittedApplicantHasJoined(): void
    {
        $this->groupId = 1;

        self::assertTrue($this->state(submitted: true)->hasJoined());
    }

    public function testABusinessGroupHasJoinedWithoutAnyApplication(): void
    {
        $this->groupId = 4;
        self::assertTrue($this->state()->hasJoined());

        $this->groupId = 7;
        self::assertTrue($this->state()->hasJoined(), 'a tier group is a business group too');
    }

    public function testTheAnswerIsCachedPerGroupAndReAskedWhenTheGroupChanges(): void
    {
        $this->groupId = 1;
        $state = $this->state();

        self::assertFalse($state->isBusinessMember());
        self::assertFalse($state->isBusinessMember());
        self::assertSame(1, $this->codeLookups);

        // An admin moves the customer into a tier; SyncCustomerGroup updates the session group.
        $this->groupId = 7;
        self::assertTrue($state->isBusinessMember());
        self::assertSame(2, $this->codeLookups);
    }
}
