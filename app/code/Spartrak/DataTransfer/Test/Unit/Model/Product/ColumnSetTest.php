<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Test\Unit\Model\Product;

use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Eav\Model\Config as EavConfig;
use PHPUnit\Framework\TestCase;
use Spartrak\DataTransfer\Model\AdminLanguage;
use Spartrak\DataTransfer\Model\Config;
use Spartrak\DataTransfer\Model\Product\ColumnSet;

/**
 * @covers \Spartrak\DataTransfer\Model\Product\ColumnSet
 */
class ColumnSetTest extends TestCase
{
    /** The four image roles, the extra images and the alt text, in sheet order. */
    private const IMAGES = [
        'base_image', 'small_image', 'thumbnail_image', 'swatch_image', 'additional_images', 'base_image_label',
    ];

    /**
     * @param string[] $configured the admin multiselect
     * @param string[] $missing attribute codes that do not exist
     */
    private function columnSet(array $configured, array $missing = []): ColumnSet
    {
        $definitions = [
            'item_code' => ['text', 'varchar', 'Item Code', false],
            'item_code_2' => ['text', 'varchar', 'Item Code 2', false],
            'brand' => ['select', 'int', 'Brand', false],
            'model' => ['select', 'int', 'Model', false],
            'manufacturer' => ['select', 'int', 'Manufacturer', false],
            // Its English store label collides with `manufacturer` (live data).
            'part_manufacturer' => ['select', 'int', 'Part Manufacturer', false, ['الشركة المصنعة', 'Manufacturer']],
            'origin' => ['select', 'int', 'Origin', false, ['المنشأ', 'Made in']],
            'oversize' => ['select', 'int', 'Oversize Grade', false, ['المقاس', 'Made in']],
            'name' => ['text', 'varchar', 'Product Name', true],
            'price' => ['price', 'decimal', 'Price', false],
        ];

        $eavConfig = $this->createMock(EavConfig::class);
        $eavConfig->method('getAttribute')->willReturnCallback(
            function (string $entity, string $code) use ($definitions, $missing) {
                $attribute = $this->getMockBuilder(Attribute::class)
                    ->disableOriginalConstructor()
                    ->onlyMethods([
                        'getId', 'getAttributeCode', 'getFrontendInput', 'getBackendType',
                        'isScopeStore', 'getStoreLabels',
                    ])
                    // A magic data getter on this class.
                    ->addMethods(['getFrontendLabel'])
                    ->getMock();
                [$input, $backend, $label, $storeScoped] = $definitions[$code] ?? ['text', 'varchar', $code, false];
                $storeLabels = $definitions[$code][4] ?? [];

                $attribute->method('getId')->willReturn(in_array($code, $missing, true) ? null : 1);
                $attribute->method('getAttributeCode')->willReturn($code);
                $attribute->method('getFrontendInput')->willReturn($input);
                $attribute->method('getBackendType')->willReturn($backend);
                $attribute->method('getFrontendLabel')->willReturn($label);
                $attribute->method('isScopeStore')->willReturn($storeScoped);
                $attribute->method('getStoreLabels')->willReturn($storeLabels);

                return $attribute;
            }
        );

        $config = $this->createMock(Config::class);
        $config->method('getProductAttributes')->willReturn($configured);

        $language = $this->createMock(AdminLanguage::class);
        $language->method('isArabic')->willReturn(false);

        return new ColumnSet($eavConfig, $config, $language);
    }

    /**
     * @param array<int, array{code: string}> $columns
     * @return string[]
     */
    private function codes(array $columns): array
    {
        return array_column($columns, 'code');
    }

    public function testTheRequiredColumnsAreAlwaysExportedRightAfterIdentity(): void
    {
        self::assertSame(
            [
                'sku', 'attribute_set_code', 'product_type',
                'item_code', 'item_code_2', 'brand', 'model', 'manufacturer', 'name', 'price',
                ...self::IMAGES, 'category_ids', 'category_names', 'qty', 'is_in_stock',
            ],
            $this->codes($this->columnSet(['name', 'price'])->forExport(null))
        );
    }

    public function testAConfiguredRequiredColumnIsNotRepeated(): void
    {
        // The importer refuses a sheet that names a column twice.
        $codes = $this->codes($this->columnSet(['brand', 'model', 'name', 'item_code', 'item_code_2', 'manufacturer'])->forExport(null));

        self::assertSame(1, array_count_values($codes)['brand']);
        self::assertSame(1, array_count_values($codes)['model']);
        self::assertSame(1, array_count_values($codes)['manufacturer']);
        self::assertSame(1, array_count_values($codes)['item_code']);
        self::assertSame(1, array_count_values($codes)['item_code_2']);
    }

    public function testEvenAnEmptyAdminSelectionKeepsTheRequiredColumns(): void
    {
        self::assertSame(
            [
                'sku', 'attribute_set_code', 'product_type',
                'item_code', 'item_code_2', 'brand', 'model', 'manufacturer',
                ...self::IMAGES, 'category_ids', 'category_names', 'qty', 'is_in_stock',
            ],
            $this->codes($this->columnSet([])->forExport(null))
        );
    }

    public function testBothColumnsRoundTripOnImport(): void
    {
        $import = $this->columnSet([])->forImport();

        self::assertSame('item_code', $import['item_code']['attribute']);
        self::assertSame('text', $import['item_code']['kind']);
        self::assertSame('item_code_2', $import['item_code_2']['attribute']);
        self::assertSame('select', $import['model']['kind']);
        self::assertSame('select', $import['brand']['kind']);
        self::assertSame('select', $import['manufacturer']['kind']);
    }

    public function testAGlobalRequiredColumnStaysOffAStoreViewSheet(): void
    {
        self::assertSame(
            ['sku', 'store_view_code', 'name'],
            $this->codes($this->columnSet(['name', 'price'])->forExport(1))
        );
    }

    public function testCategoriesAreDefaultScopeOnlyAndTheNamesAreReadOnly(): void
    {
        $columnSet = $this->columnSet([]);

        self::assertNotContains('category_ids', $this->codes($columnSet->forExport(1)));
        self::assertSame('categories', $columnSet->forImport()['category_ids']['kind']);
        self::assertSame('info', $columnSet->forImport()['category_names']['kind']);
    }

    public function testImagesAreDefaultScopeOnlyAndUseMagentosImportNames(): void
    {
        $columnSet = $this->columnSet([]);
        $columns = $columnSet->forImport();

        self::assertSame([], array_intersect(self::IMAGES, $this->codes($columnSet->forExport(1))));
        self::assertSame('image', $columns['base_image']['attribute']);
        self::assertSame('thumbnail', $columns['thumbnail_image']['attribute']);
        self::assertSame('images', $columns['additional_images']['kind']);
        self::assertSame('image_label', $columns['base_image_label']['attribute']);
    }

    public function testAnAttributeThatDoesNotExistYetIsSkipped(): void
    {
        self::assertNotContains(
            'item_code',
            $this->codes($this->columnSet([], ['item_code'])->forExport(null))
        );
    }

    public function testAHeaderNamedLikeTwoAttributesGoesToTheOneThatOwnsTheName(): void
    {
        $index = $this->columnSet(['part_manufacturer'])->labelIndex();

        // "Manufacturer" is manufacturer's own label and code; part_manufacturer
        // only has it as a store label.
        self::assertSame('manufacturer', $index['manufacturer']);
        self::assertSame('part_manufacturer', $index['الشركة المصنعة']);
    }

    public function testANameTwoColumnsClaimEquallyIsDroppedNotGuessed(): void
    {
        $index = $this->columnSet(['origin', 'oversize'])->labelIndex();

        self::assertArrayNotHasKey('made in', $index);
        self::assertSame('origin', $index['المنشأ']);
    }

    public function testARetiredAttributeIsNotExportedEvenWhenConfigured(): void
    {
        self::assertNotContains(
            'part_manufacturer',
            $this->codes($this->columnSet(['part_manufacturer', 'name'])->forExport(null))
        );
    }

    public function testAnOldSheetWithARetiredColumnStillImportsWithTheColumnIgnored(): void
    {
        $import = $this->columnSet([])->forImport();

        self::assertSame('info', $import['part_manufacturer']['kind']);
    }
}
