<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Test\Unit\Model\Product;

use PHPUnit\Framework\TestCase;
use Spartrak\DataTransfer\Model\Product\RowComparator;

/**
 * @covers \Spartrak\DataTransfer\Model\Product\RowComparator
 */
class RowComparatorTest extends TestCase
{
    private const COLUMNS = [
        'sku' => ['code' => 'sku', 'attribute' => null, 'kind' => 'text', 'label' => 'SKU'],
        'attribute_set_code' => ['code' => 'attribute_set_code', 'attribute' => null, 'kind' => 'text', 'label' => 'Set'],
        'name' => ['code' => 'name', 'attribute' => 'name', 'kind' => 'text', 'label' => 'Name'],
        'price' => ['code' => 'price', 'attribute' => 'price', 'kind' => 'number', 'label' => 'Price'],
        'product_online' => ['code' => 'product_online', 'attribute' => 'status', 'kind' => 'status', 'label' => 'Status'],
        'brand' => ['code' => 'brand', 'attribute' => 'brand', 'kind' => 'select', 'label' => 'Brand'],
        'cylinders' => ['code' => 'cylinders', 'attribute' => 'cylinders', 'kind' => 'multiselect', 'label' => 'Cyl'],
        'special_price_from_date' => ['code' => 'special_price_from_date', 'attribute' => 'special_from_date', 'kind' => 'date', 'label' => 'From'],
        'category_ids' => ['code' => 'category_ids', 'attribute' => null, 'kind' => 'categories', 'label' => 'Category IDs'],
        'category_names' => ['code' => 'category_names', 'attribute' => null, 'kind' => 'info', 'label' => 'Categories'],
        'base_image' => ['code' => 'base_image', 'attribute' => 'image', 'kind' => 'image', 'label' => 'Main image'],
        'additional_images' => ['code' => 'additional_images', 'attribute' => null, 'kind' => 'images', 'label' => 'More images'],
    ];

    private const STORED = [
        'sku' => 'P-1',
        'attribute_set_code' => 'Default',
        'name' => "طلمبة زيت\r\nPerkins",
        'price' => 1250.0,
        'product_online' => 1,
        'brand' => 'John Deere',
        'cylinders' => '4,6',
        'special_price_from_date' => '2026-10-01',
        'category_ids' => '11,67',
        'category_names' => "المحرك › بستم وشنبر وشميز\nالمحرك › بستم وشنبر وشميز › بستم",
        'base_image' => '/0/0/0001.jpg',
        'additional_images' => '/0/0/0001-2.jpg,/0/0/0001-3.jpg',
    ];

    /**
     * @dataProvider unchanged
     * @param array<string, string> $sheet
     */
    public function testUnchanged(array $sheet): void
    {
        self::assertTrue((new RowComparator())->isUnchanged($sheet, self::STORED, self::COLUMNS));
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function unchanged(): array
    {
        return [
            'exported row as Excel hands it back' => [[
                'sku' => 'P-1', 'attribute_set_code' => 'Default', 'name' => "طلمبة زيت\nPerkins",
                'price' => '1250', 'product_online' => '1', 'brand' => 'john deere ',
                'cylinders' => '6,4', 'special_price_from_date' => '2026-10-01',
            ]],
            'empty cells mean leave it' => [['sku' => 'P-1', 'price' => '', 'name' => '']],
            'attribute set is ignored for an existing product' => [['sku' => 'P-1', 'attribute_set_code' => 'Other']],
            'same categories in another order' => [['sku' => 'P-1', 'category_ids' => '67,11']],
            // The importer blanks a read-only cell; even if it did not, it is never a change.
            'edited read-only names' => [['sku' => 'P-1', 'category_names' => 'anything']],
            'same images, extras in another order' => [[
                'sku' => 'P-1', 'base_image' => '/0/0/0001.jpg', 'additional_images' => '/0/0/0001-3.jpg,/0/0/0001-2.jpg',
            ]],
        ];
    }

    /**
     * @dataProvider changed
     * @param array<string, string> $sheet
     */
    public function testChanged(array $sheet): void
    {
        self::assertFalse((new RowComparator())->isUnchanged($sheet, self::STORED, self::COLUMNS));
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function changed(): array
    {
        return [
            'new price' => [['sku' => 'P-1', 'price' => '1300']],
            'disabled' => [['sku' => 'P-1', 'product_online' => '2']],
            'renamed' => [['sku' => 'P-1', 'name' => 'طلمبة مياه']],
            'other brand' => [['sku' => 'P-1', 'brand' => 'Perkins']],
            'option added' => [['sku' => 'P-1', 'cylinders' => '4,6,8']],
            'cleared' => [['sku' => 'P-1', 'brand' => '__EMPTY__VALUE__']],
            'new date' => [['sku' => 'P-1', 'special_price_from_date' => '2026-11-01']],
            'moved to another category' => [['sku' => 'P-1', 'category_ids' => '11,68']],
            'removed from a category' => [['sku' => 'P-1', 'category_ids' => '11']],
            'removed from every category' => [['sku' => 'P-1', 'category_ids' => '__EMPTY__VALUE__']],
            'new main photo' => [['sku' => 'P-1', 'base_image' => '0001.jpg']],
            'a gallery photo added' => [['sku' => 'P-1', 'additional_images' => '/0/0/0001-2.jpg,/0/0/0001-3.jpg,0001-4.jpg']],
            // A stored path is a file on disk: case is part of it.
            'same path, other case' => [['sku' => 'P-1', 'base_image' => '/0/0/0001.JPG']],
        ];
    }

    public function testChangesListEachChangedFieldWithItsStoredAndNewValue(): void
    {
        self::assertSame(
            ['price' => ['1250', '1300'], 'base_image' => ['/0/0/0001.jpg', '0001.jpg']],
            (new RowComparator())->changes(
                ['sku' => 'P-1', 'price' => '1300', 'base_image' => '0001.jpg', 'name' => ''],
                self::STORED,
                self::COLUMNS
            )
        );
    }
}
