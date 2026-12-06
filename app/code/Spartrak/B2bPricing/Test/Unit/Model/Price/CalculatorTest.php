<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Test\Unit\Model\Price;

use PHPUnit\Framework\TestCase;
use Spartrak\B2bPricing\Model\Price\Calculator;

/**
 * The rule the whole feature rests on, including the client's own worked
 * example. The price-index modifier expresses the same rule in SQL; if this
 * file and that query ever disagree, a category listing and a product page
 * will show different prices for the same item.
 *
 * @covers \Spartrak\B2bPricing\Model\Price\Calculator
 */
class CalculatorTest extends TestCase
{
    private Calculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new Calculator();
    }

    /**
     * The client's example: original 100, special 80, gold tier 20% → 64.
     * The tier discount is the LAST step, so it compounds on the special
     * rather than competing with it.
     */
    public function testTheTierDiscountCompoundsOnTheSpecial(): void
    {
        self::assertSame(64.0, $this->calculator->finalPrice(100.0, 80.0, 20.0));
    }

    public function testWithNoSpecialTheDiscountComesOffTheOriginal(): void
    {
        self::assertSame(80.0, $this->calculator->finalPrice(100.0, null, 20.0));
    }

    public function testWithNoTierTheSpecialStands(): void
    {
        self::assertSame(80.0, $this->calculator->finalPrice(100.0, 80.0, 0.0));
    }

    /**
     * A special above the original is a mis-keyed value. Honouring it would
     * RAISE the price a customer is charged, which no reading of "special"
     * supports.
     */
    public function testASpecialHigherThanTheOriginalIsIgnored(): void
    {
        self::assertSame(100.0, $this->calculator->effective(100.0, 120.0));
        self::assertSame(100.0, $this->calculator->finalPrice(100.0, 120.0, 0.0));
    }

    public function testASpecialEqualToTheOriginalChangesNothing(): void
    {
        self::assertSame(100.0, $this->calculator->effective(100.0, 100.0));
    }

    /**
     * Four decimals, because catalog_product_index_price stores four and
     * Magento's own tier-price expression rounds to four. Rounding to two
     * here would make a sorted listing and a product page disagree about
     * which of two near-identical products is cheaper.
     */
    public function testTheResultIsRoundedToFourDecimalsLikeTheIndex(): void
    {
        self::assertSame(Calculator::SCALE, 4);
        // 33.33 less 15% = 28.3305
        self::assertSame(28.3305, $this->calculator->finalPrice(33.33, null, 15.0));
    }

    /**
     * @dataProvider corruptDiscounts
     */
    public function testACorruptDiscountCannotProduceAFreeOrAGrowingPrice(
        float $percent,
        float $expected
    ): void {
        self::assertSame($expected, $this->calculator->applyDiscount(100.0, $percent));
    }

    /**
     * @return array<string, array{float, float}>
     */
    public static function corruptDiscounts(): array
    {
        return [
            // Clamped, not trusted: this runs on every product render and a
            // bad row must not hand the catalogue away.
            'over one hundred' => [150.0, 0.0],
            'exactly one hundred' => [100.0, 0.0],
            'negative' => [-20.0, 100.0],
            'zero' => [0.0, 100.0],
        ];
    }

    public function testAZeroPriceStaysZero(): void
    {
        self::assertSame(0.0, $this->calculator->finalPrice(0.0, null, 20.0));
    }

    /**
     * Figma B2B Prices: the business price is what a business shopper sees
     * as the product's price (struck under a tier, alone without one).
     */
    public function testTheReferenceIsTheAudiencePriceWhenItIsLower(): void
    {
        self::assertSame(810.0, $this->calculator->reference(896.25, 810.0));
    }

    /**
     * @dataProvider listPriceReferences
     */
    public function testTheReferenceFallsBackToTheListPrice(?float $audiencePrice): void
    {
        self::assertSame(896.25, $this->calculator->reference(896.25, $audiencePrice));
    }

    /**
     * @return array<string, array{0: float|null}>
     */
    public static function listPriceReferences(): array
    {
        return [
            'no audience price' => [null],
            'keyed in above the list price' => [950.0],
            'equal to the list price' => [896.25],
            'zero' => [0.0],
        ];
    }
}
