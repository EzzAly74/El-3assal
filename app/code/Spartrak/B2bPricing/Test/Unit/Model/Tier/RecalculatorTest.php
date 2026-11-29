<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Test\Unit\Model\Tier;

use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2bPricing\Model\AssignmentMode;
use Spartrak\B2bPricing\Model\Config;
use Spartrak\B2bPricing\Model\Customer\GroupSync;
use Spartrak\B2bPricing\Model\Price\AudienceGroups;
use Spartrak\B2bPricing\Model\QualifyingMetric;
use Spartrak\B2bPricing\Model\ResourceModel\CustomerMetric;
use Spartrak\B2bPricing\Model\ResourceModel\Tier\Collection;
use Spartrak\B2bPricing\Model\ResourceModel\Tier\CollectionFactory;
use Spartrak\B2bPricing\Model\ResourceModel\TierAssignment;
use Spartrak\B2bPricing\Model\Tier;
use Spartrak\B2bPricing\Model\Tier\Recalculator;

/**
 * The run decides who gets a discount tonight. The cases that matter are the
 * ones where it must NOT act: a manual assignment, an empty state list, a
 * customer who already sits in the right band.
 *
 * @covers \Spartrak\B2bPricing\Model\Tier\Recalculator
 */
class RecalculatorTest extends TestCase
{
    private const SILVER = 1;
    private const GOLD = 2;

    private ObjectManager $objectManager;

    private TierAssignment&MockObject $assignments;

    private GroupSync&MockObject $groupSync;

    protected function setUp(): void
    {
        if (!class_exists(CollectionFactory::class)) {
            self::markTestSkipped(CollectionFactory::class . ' has not been generated.');
        }

        $this->objectManager = new ObjectManager($this);
        $this->assignments = $this->createMock(TierAssignment::class);
        $this->groupSync = $this->createMock(GroupSync::class);
    }

    public function testACustomerWhoHasOutgrownTheirBandIsPromoted(): void
    {
        $this->assignments->method('all')->willReturn([
            42 => ['tier_id' => self::SILVER, 'is_manual' => false],
        ]);

        $this->assignments->expects(self::once())
            ->method('assign')
            ->with(self::GOLD, [42], false, null);
        $this->assignments->expects(self::never())->method('unassign');

        $summary = $this->recalculator([42 => 150000.0])->run();

        self::assertSame(1, $summary->promoted);
        self::assertSame(0, $summary->removed);
    }

    /**
     * The half of the rule a "LEFT JOIN, not a filter" query exists for: a
     * customer whose qualifying orders have aged out measures zero and has
     * to come back DOWN, or a tier becomes something you can only climb.
     */
    public function testACustomerWhoNoLongerQualifiesIsTakenOut(): void
    {
        $this->assignments->method('all')->willReturn([
            42 => ['tier_id' => self::GOLD, 'is_manual' => false],
        ]);

        $this->assignments->expects(self::never())->method('assign');
        $this->assignments->expects(self::once())->method('unassign')->with([42]);

        $summary = $this->recalculator([42 => 0.0])->run();

        self::assertSame(1, $summary->removed);
    }

    /**
     * The flag that stops the first nightly run from quietly undoing every
     * hand-picked strategic account.
     */
    public function testAManualAssignmentIsNeverTouched(): void
    {
        $this->assignments->method('all')->willReturn([
            42 => ['tier_id' => self::SILVER, 'is_manual' => true],
        ]);

        $this->assignments->expects(self::never())->method('assign');
        $this->assignments->expects(self::never())->method('unassign');

        $summary = $this->recalculator([42 => 999999.0])->run();

        self::assertSame(1, $summary->keptManual);
        self::assertSame(0, $summary->changed());
    }

    public function testACustomerAlreadyInTheRightBandIsLeftAlone(): void
    {
        $this->assignments->method('all')->willReturn([
            42 => ['tier_id' => self::GOLD, 'is_manual' => false],
        ]);

        $this->assignments->expects(self::never())->method('assign');
        $this->assignments->expects(self::never())->method('unassign');

        self::assertSame(0, $this->recalculator([42 => 150000.0])->run()->changed());
    }

    /**
     * Bands are half-open, so the customer on exactly the boundary belongs
     * to the band that STARTS there.
     */
    public function testTheBoundaryBelongsToTheHigherBand(): void
    {
        $this->assignments->method('all')->willReturn([]);

        $this->assignments->expects(self::once())
            ->method('assign')
            ->with(self::GOLD, [42], false, null);

        $this->recalculator([42 => 100000.0])->run();
    }

    /**
     * Every customer would measure zero and be demoted. Acting on that would
     * strip a shop of its negotiated pricing overnight, so the run refuses.
     */
    public function testAnEmptyStateListStopsTheRunRatherThanDemotingEverybody(): void
    {
        $this->assignments->expects(self::never())->method('unassign');

        $summary = $this->recalculator([42 => 0.0], states: [])->run();

        self::assertTrue($summary->wasSkipped());
    }

    public function testWithNoAutomaticTiersNothingRuns(): void
    {
        $this->assignments->expects(self::never())->method('assign');

        $summary = $this->recalculator([42 => 150000.0], tiers: [])->run();

        self::assertTrue($summary->wasSkipped());
    }

    /**
     * @param array<int, float> $metrics
     * @param array<int, array<string, mixed>>|null $tiers
     * @param string[] $states
     */
    private function recalculator(
        array $metrics,
        ?array $tiers = null,
        array $states = ['complete']
    ): Recalculator {
        $tiers ??= [
            ['tier_id' => self::SILVER, 'qualify_from' => 50000, 'qualify_to' => 100000],
            ['tier_id' => self::GOLD, 'qualify_from' => 100000, 'qualify_to' => null],
        ];

        $collection = $this->createMock(Collection::class);
        $collection->method('addAutomaticFilter')->willReturnSelf();
        $collection->method('getItems')->willReturn(array_map(
            fn (array $row): Tier => $this->tier($row),
            $tiers
        ));

        $collectionFactory = $this->getMockBuilder(CollectionFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['create'])
            ->getMock();
        $collectionFactory->method('create')->willReturn($collection);

        $config = $this->createMock(Config::class);
        $config->method('metric')->willReturn(QualifyingMetric::ORDER_TOTAL);
        $config->method('windowMonths')->willReturn(0);
        $config->method('qualifyingOrderStates')->willReturn($states);

        $audienceGroups = $this->createMock(AudienceGroups::class);
        $audienceGroups->method('map')->willReturn([
            5 => ['audience' => AccountType::DISTRIBUTOR, 'discount' => 0.0, 'tier_id' => null],
        ]);

        $customerMetric = $this->createMock(CustomerMetric::class);
        $customerMetric->method('forGroups')->willReturn($metrics);

        $this->groupSync->method('sync')->willReturn(0);

        return new Recalculator(
            $collectionFactory,
            $config,
            $audienceGroups,
            $customerMetric,
            $this->assignments,
            $this->groupSync
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function tier(array $row): Tier
    {
        /** @var Tier $tier */
        $tier = $this->objectManager->getObject(Tier::class);
        $tier->setData(array_merge(
            ['assignment_mode' => AssignmentMode::AUTOMATIC, 'is_active' => 1, 'discount_percent' => 10],
            $row
        ));

        return $tier;
    }
}
