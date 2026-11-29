<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Test\Unit\Model;

use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2bPricing\Model\AssignmentMode;
use Spartrak\B2bPricing\Model\Tier;

/**
 * The entity's job is to hand back definite types from a row that is all
 * strings and nulls, and to map an audience onto the right group column.
 * Both are things a caller would otherwise get subtly wrong in a price
 * calculation.
 *
 * @covers \Spartrak\B2bPricing\Model\Tier
 */
class TierTest extends TestCase
{
    private ObjectManager $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = new ObjectManager($this);
    }

    public function testDecimalsComeBackAsFloatsNotStrings(): void
    {
        $tier = $this->tier(['discount_percent' => '12.50']);

        self::assertSame(12.5, $tier->getDiscountPercent());
    }

    public function testAnEmptyBoundIsNullAndNotZero(): void
    {
        // The distinction decides whether the top tier matches everybody
        // above its floor or nobody at all.
        $tier = $this->tier(['qualify_from' => '100000.0000', 'qualify_to' => '']);

        self::assertSame(100000.0, $tier->getQualifyFrom());
        self::assertNull($tier->getQualifyTo());
    }

    public function testAnUnrecognisedAssignmentModeFallsBackToManual(): void
    {
        // Manual is the mode that moves nobody by itself. Falling back to
        // automatic would let a corrupt row start reassigning customers.
        $tier = $this->tier(['assignment_mode' => 'whatever']);

        self::assertSame(AssignmentMode::MANUAL, $tier->getAssignmentMode());
        self::assertFalse($tier->isAutomatic());
    }

    public function testEachAudienceReadsItsOwnGroupColumn(): void
    {
        $tier = $this->tier([
            'group_company_id' => '7',
            'group_distributor_id' => '9',
        ]);

        self::assertSame(7, $tier->getGroupIdFor(AccountType::COMPANY));
        self::assertSame(9, $tier->getGroupIdFor(AccountType::DISTRIBUTOR));
        self::assertSame(
            [AccountType::COMPANY => 7, AccountType::DISTRIBUTOR => 9],
            $tier->getGroupIds()
        );
    }

    /**
     * A foreign key with ON DELETE SET NULL can leave either column empty, and
     * an un-provisioned tier has both empty. Zero is not a customer group, so
     * it has to read as "not provisioned" too — otherwise the provisioner
     * would think there was nothing to do.
     */
    public function testAnUnprovisionedGroupReadsAsNull(): void
    {
        $tier = $this->tier(['group_company_id' => null, 'group_distributor_id' => 0]);

        self::assertNull($tier->getGroupIdFor(AccountType::COMPANY));
        self::assertNull($tier->getGroupIdFor(AccountType::DISTRIBUTOR));
        self::assertSame([], $tier->getGroupIds());
    }

    public function testSettingAGroupWritesTheAudiencesOwnColumn(): void
    {
        $tier = $this->tier([]);

        $tier->setGroupIdFor(AccountType::DISTRIBUTOR, 11);

        self::assertNull($tier->getData('group_company_id'));
        self::assertSame(11, $tier->getData('group_distributor_id'));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function tier(array $data): Tier
    {
        /** @var Tier $tier */
        $tier = $this->objectManager->getObject(Tier::class);
        $tier->setData($data);

        return $tier;
    }
}
