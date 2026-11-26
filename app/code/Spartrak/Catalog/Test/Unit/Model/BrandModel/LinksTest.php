<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Test\Unit\Model\BrandModel;

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Spartrak\Catalog\Model\BrandModel\Links;
use Spartrak\Catalog\Model\BrandModel\OptionLabels;
use Spartrak\Catalog\Model\ResourceModel\BrandModelLink;

/**
 * @covers \Spartrak\Catalog\Model\BrandModel\Links
 */
class LinksTest extends TestCase
{
    private const BRAND_ATTRIBUTE = 83;

    private const MODEL_ATTRIBUTE = 42;

    private BrandModelLink&MockObject $resource;

    private Links $links;

    protected function setUp(): void
    {
        $this->resource = $this->createMock(BrandModelLink::class);

        $labels = $this->createMock(OptionLabels::class);
        $labels->method('attributeId')->willReturnMap([
            ['brand', self::BRAND_ATTRIBUTE],
            ['model', self::MODEL_ATTRIBUTE],
        ]);

        $this->links = new Links($this->resource, $labels);
    }

    public function testAModelLinkedToBrandsOnlyPairsWithThoseBrands(): void
    {
        // "80" is linked to Fiat (1), Russia (2) and Zetor (3).
        $this->resource->method('getBrandIdsForModels')->willReturn([80 => [1, 2, 3]]);

        self::assertTrue($this->links->isAllowed(2, 80));
        self::assertFalse($this->links->isAllowed(9, 80));
    }

    public function testAnUnlinkedModelIsUnconstrained(): void
    {
        $this->resource->method('getBrandIdsForModels')->willReturn([]);

        self::assertTrue($this->links->isAllowed(9, 77));
    }

    public function testAMissingBrandOrModelHasNoPairToCheck(): void
    {
        $this->resource->expects(self::never())->method('getBrandIdsForModels');

        self::assertTrue($this->links->isAllowed(0, 80));
        self::assertTrue($this->links->isAllowed(5, 0));
    }

    /**
     * One SKU, several models: the rule is applied to each and only the
     * entries that break it come back.
     */
    public function testRejectedModelsNamesEveryModelTheBrandMayNotCarry(): void
    {
        $this->resource->expects(self::once())
            ->method('getBrandIdsForModels')
            // 80 is Fiat/Russia/Zetor, 1104 is Perkins only, 6C is unlinked.
            ->willReturn([80 => [1, 2, 3], 1104 => [7]]);

        // Asked as Fiat: 80 is hers, 1104 is not, 6C is nobody's.
        self::assertSame([1104], $this->links->rejectedModels([1], [80, 1104, 6]));
    }

    /**
     * A part that fits several makes. 1104 is Perkins's alone, so adding
     * Perkins to the product makes it legal — the rule is AT LEAST ONE of the
     * product's brands, not all of them.
     */
    public function testAModelIsLegalWhenANY_OfTheProductsBrandsOwnsIt(): void
    {
        $this->resource->method('getBrandIdsForModels')->willReturn([80 => [1, 2, 3], 1104 => [7]]);

        self::assertSame([], $this->links->rejectedModels([1, 7], [80, 1104]));
    }

    public function testAModelIsRejectedOnlyWhenNoneOfTheBrandsOwnsIt(): void
    {
        $this->resource->method('getBrandIdsForModels')->willReturn([80 => [1, 2, 3], 1104 => [7]]);

        // Fiat and Zetor, neither of which owns 1104.
        self::assertSame([1104], $this->links->rejectedModels([1, 3], [80, 1104]));
    }

    public function testRejectedModelsAcceptsAFullyLinkedList(): void
    {
        $this->resource->method('getBrandIdsForModels')->willReturn([80 => [1, 2], 90 => [1]]);

        self::assertSame([], $this->links->rejectedModels([1], [80, 90]));
    }

    public function testRejectedModelsHasNoPairToCheckWithoutABrand(): void
    {
        $this->resource->expects(self::never())->method('getBrandIdsForModels');

        self::assertSame([], $this->links->rejectedModels([], [80, 1104]));
        self::assertSame([], $this->links->rejectedModels([0, -2], [80, 1104]));
        self::assertSame([], $this->links->rejectedModels([1], []));
    }

    /**
     * However many brands are on the product, the models are read once.
     */
    public function testTheModelsAreReadInOneQueryWhateverTheBrandCount(): void
    {
        $this->resource->expects(self::once())
            ->method('getBrandIdsForModels')
            ->willReturn([1104 => [7]]);

        self::assertSame([1104], $this->links->rejectedModels([1, 2, 3, 4], [80, 1104]));
    }

    /**
     * A product may not carry the same model twice, and a sheet that names it
     * twice must not report it twice.
     */
    public function testRejectedModelsReportsEachModelOnce(): void
    {
        $this->resource->method('getBrandIdsForModels')->willReturn([1104 => [7]]);

        self::assertSame([1104], $this->links->rejectedModels([1], [1104, 1104, 0, -3]));
    }

    public function testPreloadingReadsManyModelsInOneQuery(): void
    {
        $this->resource->expects(self::once())
            ->method('getBrandIdsForModels')
            ->with([80, 81])
            ->willReturn([80 => [1]]);

        $this->links->preloadModels([80, 81, 80]);

        self::assertSame([1], $this->links->getBrandIds(80));
        self::assertSame([], $this->links->getBrandIds(81));
    }

    public function testReplaceWritesCleanIdsWhenEveryIdBelongsToItsAttribute(): void
    {
        $this->resource->method('filterOptionIds')->willReturnMap([
            [self::BRAND_ATTRIBUTE, [1], [1]],
            [self::MODEL_ATTRIBUTE, [80, 81], [80, 81]],
        ]);
        $this->resource->expects(self::once())->method('replace')->with([1 => [80, 81]]);

        $this->links->replace([1 => ['80', 81, 80, 0]]);
    }

    public function testAnIdOfTheWrongAttributeRejectsTheWholeCall(): void
    {
        $this->resource->method('filterOptionIds')->willReturnMap([
            [self::BRAND_ATTRIBUTE, [1], [1]],
            // 99 is not a `model` option.
            [self::MODEL_ATTRIBUTE, [80, 99], [80]],
        ]);
        $this->resource->expects(self::never())->method('replace');

        $this->expectException(LocalizedException::class);
        $this->links->replace([1 => [80, 99]]);
    }

    public function testAnUnknownBrandRejectsTheWholeCall(): void
    {
        $this->resource->method('filterOptionIds')->willReturn([]);
        $this->resource->expects(self::never())->method('replace');

        $this->expectException(LocalizedException::class);
        $this->links->replace([7 => [80]]);
    }
}
