<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Test\Unit\Model\Group;

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\Group\GroupCode;

/**
 * The 32-character ceiling on customer_group.customer_group_code is the whole
 * reason MAX_TIER_CODE_LENGTH exists, so the test that matters most here is
 * the one asserting a code at the limit still fits.
 *
 * @covers \Spartrak\B2b\Model\Group\GroupCode
 */
class GroupCodeTest extends TestCase
{
    /** customer_group.customer_group_code — module-customer/etc/db_schema.xml. */
    private const COLUMN_WIDTH = 32;

    public function testTheLongestPermittedTierCodeStillFitsTheColumn(): void
    {
        $longestCode = str_repeat('x', GroupCode::MAX_TIER_CODE_LENGTH);

        foreach (AccountType::all() as $accountType) {
            $groupCode = GroupCode::forTier($accountType, $longestCode);

            self::assertLessThanOrEqual(
                self::COLUMN_WIDTH,
                strlen($groupCode),
                sprintf('"%s" would be truncated by the database.', $groupCode)
            );
        }
    }

    public function testAnOverlongTierCodeIsRefusedRatherThanTruncated(): void
    {
        $this->expectException(LocalizedException::class);

        GroupCode::forTier(
            AccountType::DISTRIBUTOR,
            str_repeat('x', GroupCode::MAX_TIER_CODE_LENGTH + 1)
        );
    }

    public function testAnEmptyTierCodeIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        GroupCode::forTier(AccountType::COMPANY, '');
    }

    public function testARetailTypeHasNoGroupCode(): void
    {
        $this->expectException(LocalizedException::class);

        GroupCode::base('');
    }

    public function testBaseCodesAreDistinctAndStable(): void
    {
        self::assertSame('B2B Company', GroupCode::base(AccountType::COMPANY));
        self::assertSame('B2B Distributor', GroupCode::base(AccountType::DISTRIBUTOR));
    }

    public function testTierCodesHangOffTheirBase(): void
    {
        self::assertSame('B2B Company-gold', GroupCode::forTier(AccountType::COMPANY, 'gold'));
        self::assertSame(
            'B2B Distributor-gold',
            GroupCode::forTier(AccountType::DISTRIBUTOR, 'gold')
        );
    }

    /**
     * @dataProvider managedCodes
     */
    public function testEveryGroupThisFeatureCreatesIsRecognisedAsManaged(string $groupCode): void
    {
        self::assertTrue(GroupCode::isManaged($groupCode));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function managedCodes(): array
    {
        return [
            'company base' => ['B2B Company'],
            'distributor base' => ['B2B Distributor'],
            'company tier' => ['B2B Company-platinum'],
            'distributor tier' => ['B2B Distributor-platinum'],
        ];
    }

    /**
     * @dataProvider foreignCodes
     */
    public function testGroupsThisFeatureDoesNotOwnAreLeftAlone(string $groupCode): void
    {
        self::assertFalse(GroupCode::isManaged($groupCode));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function foreignCodes(): array
    {
        return [
            'magento default' => ['General'],
            'guests' => ['NOT LOGGED IN'],
            'wholesale' => ['Wholesale'],
            // A near miss: an admin group that merely mentions B2B must not be
            // protected, or the admin can never delete their own group.
            'admin named group' => ['Staff B2B'],
        ];
    }
}
