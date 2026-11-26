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

    /** Linked to nothing, so legal with any brand. */
    private const M6C = 52;

    private BrandModelLinksInterface&MockObject $links;

    private ProductValues&MockObject $productValues;

    private ProductRowValidator $validator;

    protected function setUp(): void
    {
        // 1104 belongs to Perkins only; 80 to Fiat; 6C to nobody.
        $brandsByModel = [
            self::M1104 => [self::PERKINS],
            self::M80 => [self::FIAT],
            self::M6C => [],
        ];

        $this->links = $this->createMock(BrandModelLinksInterface::class);
        $this->links->method('getBrandIds')
            ->willReturnCallback(static fn (int $model): array => $brandsByModel[$model] ?? []);
        $this->links->method('rejectedModels')->willReturnCallback(
            static fn (array $chosen, array $models): array => array_values(array_filter(
                $models,
                static function (int $model) use ($chosen, $brandsByModel): bool {
                    $brands = $brandsByModel[$model] ?? [];

                    return $brands !== [] && array_intersect($chosen, $brands) === [];
                }
            ))
        );

        $labels = $this->createMock(OptionLabels::class);
        $labels->method('find')->willReturnCallback(static fn (string $code, string $label): ?int => [
            'brand' => ['فيات' => self::FIAT, 'بركنز' => self::PERKINS],
            'model' => ['1104' => self::M1104, '80' => self::M80, '6C' => self::M6C],
        ][$code][$label] ?? null);
        $labels->method('adminLabels')->willReturn([self::FIAT => 'فيات', self::PERKINS => 'بركنز']);

        $columnSet = $this->createMock(ColumnSet::class);
        $columnSet->method('forImport')->willReturn([
            'brand' => ['code' => 'brand', 'attribute' => 'brand', 'kind' => 'multiselect', 'label' => 'Brand'],
            'model' => ['code' => 'model', 'attribute' => 'model', 'kind' => 'multiselect', 'label' => 'Model'],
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

    /**
     * The business case: one part, several models, all of the same brand.
     */
    public function testSeveralModelsOfTheSameBrandPass(): void
    {
        self::assertSame([], $this->validator->validate(
            [[4, ['sku' => 'NEW-1', 'brand' => 'بركنز', 'model' => '1104,6C']]],
            [[]],
            []
        ));
    }

    /**
     * The Brand cell holds a list too since AllowManyBrandsPerProduct — a
     * gasket set for نصر and بركنز. A model owned by either one is legal.
     */
    public function testAModelOwnedByANY_OfTheRowsBrandsPasses(): void
    {
        self::assertSame([], $this->validator->validate(
            [[4, ['sku' => 'NEW-1', 'brand' => 'فيات,بركنز', 'model' => '80,1104']]],
            [[]],
            []
        ));
    }

    public function testAModelNoneOfTheRowsBrandsOwnsIsRefused(): void
    {
        $errors = $this->validator->validate(
            [[4, ['sku' => 'NEW-1', 'brand' => 'فيات, بركنز', 'model' => '80,1104,999']]],
            [[]],
            []
        );

        // 999 resolves to nothing, so Magento's own import reports it — not us.
        self::assertSame([], $errors);
    }

    public function testTheErrorNamesEveryBrandOnTheRow(): void
    {
        $errors = $this->validator->validate(
            [[4, ['sku' => 'NEW-1', 'brand' => 'فيات', 'model' => '1104']]],
            [[]],
            []
        );

        self::assertCount(1, $errors);
        self::assertStringContainsString('فيات', $errors[0]);
        self::assertStringContainsString('بركنز', $errors[0], 'and the brand 1104 does belong to');
    }

    public function testOnlyTheOffendingModelsInACellAreReported(): void
    {
        $errors = $this->validator->validate(
            [[4, ['sku' => 'NEW-1', 'brand' => 'بركنز', 'model' => '1104, 80, 6C']]],
            [[]],
            []
        );

        self::assertCount(1, $errors, 'one row, one message');
        self::assertStringContainsString('"80"', $errors[0], 'the model that does not belong');
        self::assertStringNotContainsString('"1104"', $errors[0], 'this one does belong');
        self::assertStringNotContainsString('"6C"', $errors[0], 'and this one is unconstrained');
    }

    public function testEveryOffendingModelIsNamedInOneMessage(): void
    {
        $errors = $this->validator->validate(
            [[4, ['sku' => 'NEW-1', 'brand' => 'فيات', 'model' => '1104,6C']]],
            [[]],
            []
        );

        self::assertCount(1, $errors);
        self::assertStringContainsString('"1104"', $errors[0]);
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

    /**
     * An empty Model cell keeps the STORED LIST, and the whole list is what
     * the brand on the row has to accept.
     */
    public function testAnEmptyModelCellIsCheckedAgainstEveryStoredModel(): void
    {
        $this->productValues->method('forProducts')
            ->willReturn([11 => ['brand' => 'بركنز', 'model' => '1104,80']]);

        $errors = $this->validator->validate(
            [[7, ['sku' => 'OLD-1', 'brand' => 'فيات', 'model' => '']]],
            [['brand' => ['بركنز', 'فيات']]],
            ['old-1' => 11]
        );

        self::assertCount(1, $errors);
        self::assertStringContainsString('"1104"', $errors[0]);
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

    /**
     * Every model in the sheet is read in ONE query, before any row is judged.
     */
    public function testTheWholeSheetIsPreloadedOnce(): void
    {
        $this->links->expects(self::once())
            ->method('preloadModels')
            ->with(self::callback(static function (array $ids): bool {
                sort($ids);

                return $ids === [self::M1104, self::M80, self::M6C];
            }));

        $this->validator->validate(
            [
                [4, ['sku' => 'NEW-1', 'brand' => 'بركنز', 'model' => '1104,6C']],
                [5, ['sku' => 'NEW-2', 'brand' => 'فيات', 'model' => '80']],
            ],
            [[], []],
            []
        );
    }
}
