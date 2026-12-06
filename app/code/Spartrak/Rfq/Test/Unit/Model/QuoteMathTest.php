<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Spartrak\Rfq\Model\QuoteMath;

/**
 * Figma B3 Q-1045: the six lines it draws give exactly its totals,
 * 24,180.00 − 2,228.00 = 21,952.00, and the D4·a coupon is 5% of 21,952.00
 * = 1,097.60 → 20,854.40.
 *
 * @covers \Spartrak\Rfq\Model\QuoteMath
 */
class QuoteMathTest extends TestCase
{
    private QuoteMath $math;

    protected function setUp(): void
    {
        $this->math = new QuoteMath();
    }

    public function testADiscountedLineIsNetTimesQuantity(): void
    {
        self::assertSame(
            ['unit_price' => 729.0, 'row_total' => 5832.0],
            $this->math->line(['qty' => 8.0, 'original_price' => 810.0, 'discount_percent' => 10.0, 'is_available' => true])
        );
    }

    public function testALineWithoutADiscountKeepsItsPrice(): void
    {
        self::assertSame(
            ['unit_price' => 95.0, 'row_total' => 1900.0],
            $this->math->line(['qty' => 20.0, 'original_price' => 95.0, 'discount_percent' => null, 'is_available' => true])
        );
    }

    public function testAnUnavailableLineHasNoPrice(): void
    {
        self::assertSame(
            ['unit_price' => null, 'row_total' => null],
            $this->math->line(['qty' => 2.0, 'original_price' => 4000.0, 'discount_percent' => 10.0, 'is_available' => false])
        );
    }

    public function testTheDiscountIsClampedToZeroToHundred(): void
    {
        self::assertSame(100.0, $this->math->line(['qty' => 1.0, 'original_price' => 100.0, 'discount_percent' => -5.0, 'is_available' => true])['unit_price']);
        self::assertSame(0.0, $this->math->line(['qty' => 1.0, 'original_price' => 100.0, 'discount_percent' => 150.0, 'is_available' => true])['unit_price']);
    }

    public function testTheFigmaQuotationTotals(): void
    {
        $lines = [];

        // Figma B3, page 1.
        foreach ([[8, 810.0, 10.0], [8, 500.0, 10.0], [4, 2050.0, 10.0], [20, 95.0, null], [3, 1200.0, 10.0]] as [$qty, $price, $percent]) {
            $lines[] = $this->priced((float) $qty, $price, $percent);
        }

        // «مش متوفرة»: counts for nothing.
        $lines[] = ['qty' => 2.0, 'original_price' => null, 'unit_price' => null, 'is_available' => false];

        $totals = $this->math->totals($lines);

        self::assertSame(
            ['subtotal_original' => 24180.0, 'discount_amount' => 2228.0, 'grand_total' => 21952.0],
            $totals
        );
        self::assertSame(1097.6, $this->math->couponAmount($totals['grand_total'], 5.0));
        self::assertSame(20854.4, round($totals['grand_total'] - $this->math->couponAmount($totals['grand_total'], 5.0), 2));
    }

    /**
     * @return array{qty: float, original_price: float, unit_price: float|null, is_available: bool}
     */
    private function priced(float $qty, float $price, ?float $percent): array
    {
        $line = $this->math->line(['qty' => $qty, 'original_price' => $price, 'discount_percent' => $percent, 'is_available' => true]);

        return ['qty' => $qty, 'original_price' => $price, 'unit_price' => $line['unit_price'], 'is_available' => true];
    }

    public function testDiscountForReproducesTheClientExample(): void
    {
        $result = $this->math->discountFor(500.0, 350.0);

        self::assertSame(30.0, $result['percent']);
        self::assertTrue($result['exact']);
    }

    public function testDiscountForAnAwkwardPairIsStillExact(): void
    {
        $result = $this->math->discountFor(1234.5, 987.65);
        $line = $this->math->line([
            'qty' => 1.0,
            'original_price' => 1234.5,
            'discount_percent' => $result['percent'],
            'is_available' => true,
        ]);

        self::assertTrue($result['exact']);
        self::assertSame(987.65, $line['unit_price']);
    }

    public function testDiscountForNoReductionIsZero(): void
    {
        self::assertSame(['percent' => 0.0, 'exact' => true], $this->math->discountFor(500.0, 500.0));
    }

    /**
     * Every net from a deterministic sweep of originals up to 10,000 is
     * reproduced to the piastre by line() — the import's accuracy promise.
     */
    public function testDiscountForIsExactAcrossASweep(): void
    {
        mt_srand(20261206);

        for ($i = 0; $i < 3000; $i++) {
            $original = (float) (mt_rand(100, 1000000) / 100);
            $net = (float) (mt_rand(1, (int) ($original * 100) - 1) / 100);

            $result = $this->math->discountFor($original, $net);
            $line = $this->math->line([
                'qty' => 1.0,
                'original_price' => $original,
                'discount_percent' => $result['percent'],
                'is_available' => true,
            ]);

            self::assertTrue($result['exact'], sprintf('%s → %s', $original, $net));
            self::assertSame($net, $line['unit_price'], sprintf('%s → %s', $original, $net));
        }
    }
}
