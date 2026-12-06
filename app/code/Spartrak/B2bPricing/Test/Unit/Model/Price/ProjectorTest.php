<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Test\Unit\Model\Price;

use Magento\Catalog\Model\Product;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Spartrak\B2bPricing\Model\Price\AudienceGroups;
use Spartrak\B2bPricing\Model\Price\Calculator;
use Spartrak\B2bPricing\Model\Price\Projector;
use Spartrak\B2bPricing\Model\ResourceModel\AudiencePrice;
use Spartrak\B2bPricing\Model\Tier\Exclusions;

/**
 * One list price struck for everybody (client rule, 2026-12-06), on a REAL
 * catalog product:
 *
 *   retail                 896.25 struck, 849.99      (untouched)
 *   company, no tier       896.25 struck, 810.00
 *   company, tier 10%      896.25 struck, 729.00
 *
 * @covers \Spartrak\B2bPricing\Model\Price\Projector
 */
class ProjectorTest extends TestCase
{
    private const RETAIL = 1;
    private const COMPANY = 10;
    private const COMPANY_GOLD = 11;

    private Projector $projector;

    private AudiencePrice&MockObject $audiencePrices;

    protected function setUp(): void
    {
        $groups = $this->createMock(AudienceGroups::class);
        $groups->method('forGroup')->willReturnCallback(static fn (int $id): ?array => match ($id) {
            self::COMPANY => ['audience' => 'company', 'discount' => 0.0, 'tier_id' => null],
            self::COMPANY_GOLD => ['audience' => 'company', 'discount' => 10.0, 'tier_id' => 7],
            default => null,
        });

        $exclusions = $this->createMock(Exclusions::class);
        $exclusions->method('excludedAmong')->willReturn([]);

        $timezone = $this->createMock(TimezoneInterface::class);
        $timezone->method('isScopeDateInInterval')->willReturn(true);

        $this->audiencePrices = $this->createMock(AudiencePrice::class);

        $this->projector = new Projector($groups, new Calculator(), $exclusions, $timezone, $this->audiencePrices);
    }

    /**
     * The reported bug (2026-12-06): a tiered account's cart line — loaded by
     * a collection that did not select the audience price — was priced 10%
     * off the LIST price (500 → 450) instead of 10% off its business price
     * (350 → 315).
     */
    public function testAMissingAudiencePriceIsFetchedBeforePricing(): void
    {
        $product = $this->product(['price' => '500']);
        $product->unsetData('special_price');

        $this->audiencePrices->expects(self::once())
            ->method('forProducts')
            ->with('b2b_company_price', [42], 0)
            ->willReturn([42 => 350.0]);

        $this->projector->projectAll([$product], self::COMPANY_GOLD);

        self::assertSame(500.0, (float) $product->getData('price'));
        self::assertSame(315.0, (float) $product->getData('special_price'));
    }

    public function testALoadedAudiencePriceCostsNoQuery(): void
    {
        $this->audiencePrices->expects(self::never())->method('forProducts');

        $this->projector->projectAll([$this->product(['b2b_company_price' => '810'])], self::COMPANY_GOLD);
    }

    public function testARetailShopperCostsNoQuery(): void
    {
        $this->audiencePrices->expects(self::never())->method('forProducts');

        $this->projector->projectAll([$this->product([])], self::RETAIL);
    }

    public function testAProductWithoutAnAudiencePriceIsLookedUpOnce(): void
    {
        $product = $this->product([]);
        $this->audiencePrices->expects(self::once())->method('forProducts')->willReturn([42 => null]);

        $this->projector->projectAll([$product], self::COMPANY);
        $this->projector->figuresFor([$product], self::COMPANY);

        self::assertTrue($product->hasData('b2b_company_price'));
    }

    public function testAnUntieredCompanySeesTheListPriceStruckAndItsBusinessPrice(): void
    {
        $product = $this->product(['b2b_company_price' => '810']);

        $this->projector->projectAll([$product], self::COMPANY);

        self::assertSame(896.25, (float) $product->getData('price'));
        self::assertSame(810.0, (float) $product->getData('special_price'));
    }

    public function testATierDiscountsTheBusinessPriceAgainstTheSameListPrice(): void
    {
        $product = $this->product(['b2b_company_price' => '810']);

        $this->projector->projectAll([$product], self::COMPANY_GOLD);

        self::assertSame(896.25, (float) $product->getData('price'));
        self::assertSame(729.0, (float) $product->getData('special_price'));
    }

    /**
     * The client's own example: list 500, distributor/company 350.
     */
    public function testTheClientExampleShowsFiveHundredStruckAndThreeHundredFifty(): void
    {
        $product = $this->product(['price' => '500', 'special_price' => null, 'b2b_company_price' => '350']);

        $this->projector->projectAll([$product], self::COMPANY);

        self::assertSame(500.0, (float) $product->getData('price'));
        self::assertSame(350.0, (float) $product->getData('special_price'));
    }

    public function testAZeroAudiencePriceFallsBackToTheOriginalNotAFreeProduct(): void
    {
        $product = $this->product(['b2b_company_price' => '0']);

        $this->projector->projectAll([$product], self::COMPANY);

        self::assertSame(896.25, (float) $product->getData('price'));
        self::assertNull($product->getData('special_price'));
    }

    public function testFiguresForLeavesTheProductUntouched(): void
    {
        $product = $this->product(['b2b_company_price' => '810']);

        $figures = $this->projector->figuresFor([$product], self::COMPANY_GOLD);

        self::assertSame(['original' => 896.25, 'final' => 729.0], $figures[(int) $product->getId()]);
        self::assertSame('896.25', $product->getData('price'));
        self::assertFalse($product->hasData(Projector::SOURCE_KEY));
    }

    public function testFiguresForARetailGroupAreTheRetailOnes(): void
    {
        $product = $this->product(['b2b_company_price' => '810']);

        $figures = $this->projector->figuresFor([$product], self::RETAIL);

        self::assertSame(['original' => 896.25, 'final' => 849.99], $figures[(int) $product->getId()]);
    }

    /**
     * No business price: the B2B shopper falls back to the ORIGINAL price,
     * never the retail special (849.99 here). The tier still applies.
     */
    public function testWithoutABusinessPriceATieredShopperGetsTheTierOffTheOriginal(): void
    {
        $product = $this->product([]);

        $this->projector->projectAll([$product], self::COMPANY_GOLD);

        self::assertSame(896.25, (float) $product->getData('price'));
        self::assertSame(round(896.25 * 0.9, 4), (float) $product->getData('special_price'));
    }

    public function testWithoutABusinessPriceAnUntieredShopperPaysTheOriginal(): void
    {
        $product = $this->product([]);

        $this->projector->projectAll([$product], self::COMPANY);

        self::assertSame(896.25, (float) $product->getData('price'));
        self::assertNull($product->getData('special_price'));
    }

    /**
     * The collection load and then the quote item both project the same
     * object. The second pass must not discount the first one's output.
     */
    public function testProjectingTwiceDoesNotDiscountTwice(): void
    {
        $product = $this->product([]);

        $this->projector->projectAll([$product], self::COMPANY_GOLD);
        $this->projector->projectAll([$product], self::COMPANY_GOLD);
        $this->projector->projectAll([$product], self::COMPANY);
        $this->projector->projectAll([$product], self::COMPANY_GOLD);

        self::assertSame(896.25, (float) $product->getData('price'));
        self::assertSame(round(896.25 * 0.9, 4), (float) $product->getData('special_price'));
    }

    public function testARetailGroupGetsTheCatalogueValuesBack(): void
    {
        $product = $this->product(['b2b_company_price' => '810']);

        $this->projector->projectAll([$product], self::COMPANY_GOLD);
        $this->projector->projectAll([$product], self::RETAIL);

        self::assertSame(896.25, (float) $product->getData('price'));
        self::assertSame(849.99, (float) $product->getData('special_price'));
        self::assertSame('2026-01-01', $product->getData('special_from_date'));
        self::assertFalse($product->hasData(Projector::SOURCE_KEY));
    }

    public function testARetailShopperIsNeverTouched(): void
    {
        $product = $this->product(['b2b_company_price' => '810']);

        $this->projector->projectAll([$product], self::RETAIL);

        self::assertSame('896.25', $product->getData('price'));
        self::assertSame('849.99', $product->getData('special_price'));
    }

    /**
     * A product reloaded since its projection carries fresh catalogue values,
     * which are read rather than the stale copy.
     */
    public function testAReloadedProductIsReadAfresh(): void
    {
        $product = $this->product(['b2b_company_price' => '810']);
        $this->projector->projectAll([$product], self::COMPANY_GOLD);

        $product->setData('price', '1000');
        $product->setData('b2b_company_price', '900');
        $this->projector->projectAll([$product], self::COMPANY_GOLD);

        self::assertSame(1000.0, (float) $product->getData('price'));
        self::assertSame(810.0, (float) $product->getData('special_price'));
    }

    public function testACompositeProductIsLeftToItsChildren(): void
    {
        $product = $this->product(['b2b_company_price' => '810'], 'configurable');

        $this->projector->projectAll([$product], self::COMPANY_GOLD);

        self::assertSame('896.25', $product->getData('price'));
    }

    /**
     * @param array<string, string> $data
     */
    private function product(array $data, string $type = 'simple'): Product
    {
        // The real class, built without its constructor: the data methods the
        // projector uses need none of its injected services, and the generated
        // factories its constructor asks for do not exist outside an install.
        /** @var Product $product */
        $product = (new \ReflectionClass(Product::class))->newInstanceWithoutConstructor();
        $product->setData(array_merge([
            'entity_id' => 42,
            'store_id' => 0,
            'type_id' => $type,
            'price' => '896.25',
            'special_price' => '849.99',
            'special_from_date' => '2026-01-01',
            'special_to_date' => null,
        ], $data));

        return $product;
    }
}
