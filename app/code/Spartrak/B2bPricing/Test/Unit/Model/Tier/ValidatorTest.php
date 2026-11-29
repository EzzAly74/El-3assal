<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Test\Unit\Model\Tier;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;
use Spartrak\B2b\Model\Group\GroupCode;
use Spartrak\B2bPricing\Model\AssignmentMode;
use Spartrak\B2bPricing\Model\ResourceModel\Tier\Collection;
use Spartrak\B2bPricing\Model\ResourceModel\Tier\CollectionFactory;
use Spartrak\B2bPricing\Model\Tier;
use Spartrak\B2bPricing\Model\Tier\Validator;

/**
 * The overlap rule is worth most of this file. Two automatic tiers that can
 * both claim the same customer would make that customer's discount depend on
 * collection ordering — so the save has to be refused, and the half-open
 * boundary has to behave exactly as the form's notice promises.
 *
 * @covers \Spartrak\B2bPricing\Model\Tier\Validator
 */
class ValidatorTest extends TestCase
{
    private ObjectManager $objectManager;

    protected function setUp(): void
    {
        // The collection factory is generated code. Mirrors the guard
        // Spartrak_Catalog's setup-patch tests use for EavSetupFactory:
        // without generation available there is nothing to mock, and a
        // fatal here would look like a failing rule rather than a missing
        // class.
        if (!class_exists(CollectionFactory::class)) {
            self::markTestSkipped(CollectionFactory::class . ' has not been generated.');
        }

        $this->objectManager = new ObjectManager($this);
    }

    public function testAValidManualTierPasses(): void
    {
        $this->expectNotToPerformAssertions();

        $this->validator()->validate($this->tier());
    }

    public function testACodeLongerThanTheCustomerGroupColumnAllowsIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        $this->validator()->validate($this->tier([
            'code' => str_repeat('g', GroupCode::MAX_TIER_CODE_LENGTH + 1),
        ]));
    }

    /**
     * @dataProvider badCodes
     */
    public function testACodeThatCannotBecomeAGroupCodeIsRefused(string $code): void
    {
        $this->expectException(LocalizedException::class);

        $this->validator()->validate($this->tier(['code' => $code]));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badCodes(): array
    {
        return [
            'empty' => [''],
            'uppercase' => ['Gold'],
            'space' => ['top tier'],
            'leading hyphen' => ['-gold'],
            'punctuation' => ['gold!'],
        ];
    }

    public function testATakenCodeIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        $this->validator([], 1)->validate($this->tier());
    }

    public function testAMissingArabicNameIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        $this->validator()->validate($this->tier(['name_ar' => '  ']));
    }

    /**
     * @dataProvider badDiscounts
     */
    public function testADiscountOutsideZeroToOneHundredIsRefused(mixed $discount): void
    {
        $this->expectException(LocalizedException::class);

        $this->validator()->validate($this->tier(['discount_percent' => $discount]));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function badDiscounts(): array
    {
        return [
            'negative' => [-1],
            'over one hundred' => [101],
            'not a number' => ['ten'],
            'empty' => [''],
        ];
    }

    public function testAnAutomaticTierWithoutALowerBoundIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        $this->validator()->validate($this->tier([
            'assignment_mode' => AssignmentMode::AUTOMATIC,
            'qualify_from' => null,
        ]));
    }

    public function testAnUpperBoundBelowTheLowerBoundIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        $this->validator()->validate($this->tier([
            'assignment_mode' => AssignmentMode::AUTOMATIC,
            'qualify_from' => 100000,
            'qualify_to' => 50000,
        ]));
    }

    /**
     * The boundary the form's notice promises: 50k–100k and 100k–200k are
     * neighbours, not an overlap, and the customer on exactly 100,000 belongs
     * to the higher band.
     */
    public function testAdjacentBandsAreNotAnOverlap(): void
    {
        $this->expectNotToPerformAssertions();

        $validator = $this->validator([
            ['code' => 'silver', 'qualify_from' => 50000, 'qualify_to' => 100000],
        ]);

        $validator->validate($this->tier([
            'assignment_mode' => AssignmentMode::AUTOMATIC,
            'qualify_from' => 100000,
            'qualify_to' => 200000,
        ]));
    }

    /**
     * @dataProvider overlappingBands
     */
    public function testAnOverlappingBandIsRefused(float $from, ?float $to): void
    {
        $validator = $this->validator([
            ['code' => 'gold', 'qualify_from' => 100000, 'qualify_to' => 200000],
        ]);

        $this->expectException(LocalizedException::class);

        $validator->validate($this->tier([
            'assignment_mode' => AssignmentMode::AUTOMATIC,
            'qualify_from' => $from,
            'qualify_to' => $to,
        ]));
    }

    /**
     * @return array<string, array{float, float|null}>
     */
    public static function overlappingBands(): array
    {
        return [
            'starts inside' => [150000.0, 250000.0],
            'ends inside' => [50000.0, 150000.0],
            'contains it' => [0.0, 500000.0],
            'inside it' => [120000.0, 130000.0],
            'identical' => [100000.0, 200000.0],
            'unbounded top swallowing it' => [50000.0, null],
        ];
    }

    /**
     * Two tiers with no upper bound both claim everybody above their floor,
     * so the higher one is always shadowed — exactly the ambiguity the
     * overlap rule exists to stop.
     */
    public function testASecondUnboundedTopTierIsRefused(): void
    {
        $validator = $this->validator([
            ['code' => 'platinum', 'qualify_from' => 500000, 'qualify_to' => null],
        ]);

        $this->expectException(LocalizedException::class);

        $validator->validate($this->tier([
            'assignment_mode' => AssignmentMode::AUTOMATIC,
            'qualify_from' => 900000,
            'qualify_to' => null,
        ]));
    }

    /**
     * A disabled tier claims nobody, so blocking it would only stop an admin
     * parking a draft band while they rework the ladder.
     */
    public function testADisabledTierMayOverlapAnything(): void
    {
        $this->expectNotToPerformAssertions();

        $validator = $this->validator([
            ['code' => 'gold', 'qualify_from' => 100000, 'qualify_to' => 200000],
        ]);

        $validator->validate($this->tier([
            'assignment_mode' => AssignmentMode::AUTOMATIC,
            'qualify_from' => 100000,
            'qualify_to' => 200000,
            'is_active' => 0,
        ]));
    }

    /**
     * A validator whose collection reports $existing as the other active
     * automatic tiers, and $sameCodeCount rows already using this code.
     *
     * Built per test rather than in setUp: stubbing getIterator() twice on
     * one mock does NOT replace the first stub — PHPUnit keeps both matchers
     * and the earlier one answers — so a shared mock would silently hand
     * every overlap test an empty collection.
     *
     * @param array<int, array<string, mixed>> $existing
     */
    private function validator(array $existing = [], int $sameCodeCount = 0): Validator
    {
        $tiers = array_map(fn (array $row): Tier => $this->tier($row), $existing);

        $collection = $this->createMock(Collection::class);
        $collection->method('addExcludeTierFilter')->willReturnSelf();
        $collection->method('addFieldToFilter')->willReturnSelf();
        $collection->method('addAutomaticFilter')->willReturnSelf();
        $collection->method('getSize')->willReturn($sameCodeCount);
        $collection->method('getIterator')->willReturn(new \ArrayIterator($tiers));

        $factory = $this->getMockBuilder(CollectionFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['create'])
            ->getMock();
        $factory->method('create')->willReturn($collection);

        return new Validator($factory);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function tier(array $overrides = []): Tier
    {
        /** @var Tier $tier */
        $tier = $this->objectManager->getObject(Tier::class);
        $tier->setData(array_merge(
            [
                'code' => 'gold',
                'name_en' => 'Gold',
                'name_ar' => 'ذهبي',
                'discount_percent' => 20,
                'assignment_mode' => AssignmentMode::MANUAL,
                'is_active' => 1,
            ],
            $overrides
        ));

        return $tier;
    }
}
