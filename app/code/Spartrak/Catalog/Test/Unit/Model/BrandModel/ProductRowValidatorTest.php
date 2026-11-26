<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Test\Unit\Model\BrandModel;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Spartrak\Catalog\Api\BrandModelLinksInterface;
use Spartrak\Catalog\Model\BrandModel\OptionLabels;
use Spartrak\Catalog\Model\BrandModel\ProductRowValidator;
use Spartrak\DataTransfer\Model\Product\ColumnSet;
use Spartrak\DataTransfer\Model\Product\ProductValues;

/**
 * @covers \Spartrak\Catalog\Model\BrandModel\ProductRowValidator
 */
class ProductRowValidatorTest extends TestCase
{
    private const FIAT = 1;

    private const PERKINS = 2;

    private const M1104 = 50;

    private const M80 = 51;

    private BrandModelLinksInterface&MockObject $links;

    private ProductValues&MockObject $productValues;

    private ProductRowValidator $validator;

    protected function setUp(): void
    {
        // 1104 belongs to Perkins only; 80 to Fiat.
        $this->links = $this->createMock(BrandModelLinksInterface::class);
        $this->links->method('isAllowed')->willReturnCallback(
            static fn (int $brand, int $model): bool => match ($model) {
                self::M1104 => $brand === self::PERKINS,
                self::M80 => $brand === self::FIAT,
                default => true,
            }
        );
        $this->links->method('getBrandIds')->willReturnCallback(
            static fn (int $model): array => $model === self::M1104 ? [self::PERKINS] : [self::FIAT]
        );

        $labels = $this->createMock(OptionLabels::class);
        $labels->method('find')->willReturnCallback(static fn (string $code, string $label): ?int => [
            'brand' => ['فيات' => self::FIAT, 'بركنز' => self::PERKINS],
            'model' => ['1104' => self::M1104, '80' => self::M80],
        ][$code][$label] ?? null);
        $labels->method('adminLabels')->willReturn([self::FIAT => 'فيات', self::PERKINS => 'بركنز']);

        $columnSet = $this->createMock(ColumnSet::class);
        $columnSet->method('forImport')->willReturn([
            'brand' => ['code' => 'brand', 'attribute' => 'brand', 'kind' => 'select', 'label' => 'Brand'],
            'model' => ['code' => 'model', 'attribute' => 'model', 'kind' => 'select', 'label' => 'Model'],
        ]);

        $this->productValues = $this->createMock(ProductValues::class);

        $this->validator = new ProductRowValidator($this->links, $labels, $columnSet, $this->productValues);
    }

    public function testANewProductWithAMismatchedPairIsRefusedNamingItsRow(): void
    {
        $errors = $this->validator->validate(
            [[4, ['sku' => 'NEW-1', 'brand' => 'فيات', 'model' => '1104']]],
            [[]],
            []
        );

        self::assertCount(1, $errors);
        self::assertStringContainsString('Row 4', $errors[0]);
        self::assertStringContainsString('بركنز', $errors[0]);
    }

    public function testAMatchingPairPasses(): void
    {
        self::assertSame([], $this->validator->validate(
            [[4, ['sku' => 'NEW-1', 'brand' => 'بركنز', 'model' => '1104']]],
            [[]],
            []
        ));
    }

    public function testARowThatDoesNotChangeTheBrandOrModelIsNotChecked(): void
    {
        // A legacy mismatch, but only the price changed.
        self::assertSame([], $this->validator->validate(
            [[7, ['sku' => 'OLD-1', 'brand' => 'فيات', 'model' => '1104', 'price' => '10']]],
            [['price' => ['9', '10']]],
            ['old-1' => 11]
        ));
    }

    public function testAnEmptyCellIsCheckedWithTheStoredValue(): void
    {
        $this->productValues->expects(self::once())
            ->method('forProducts')
            ->with([11])
            ->willReturn([11 => ['brand' => 'فيات', 'model' => '80']]);

        $errors = $this->validator->validate(
            [[7, ['sku' => 'OLD-1', 'brand' => '', 'model' => '1104']]],
            [['model' => ['80', '1104']]],
            ['old-1' => 11]
        );

        self::assertCount(1, $errors);
    }

    public function testClearingTheModelLeavesNoPairToCheck(): void
    {
        self::assertSame([], $this->validator->validate(
            [[7, ['sku' => 'OLD-1', 'brand' => 'فيات', 'model' => '__EMPTY__VALUE__']]],
            [['model' => ['1104', '']]],
            ['old-1' => 11]
        ));
    }

    public function testStoreViewRowsAreNotChecked(): void
    {
        self::assertSame([], $this->validator->validate(
            [[7, ['sku' => 'NEW-1', 'store_view_code' => 'ar', 'brand' => 'فيات', 'model' => '1104']]],
            [[]],
            []
        ));
    }
}
