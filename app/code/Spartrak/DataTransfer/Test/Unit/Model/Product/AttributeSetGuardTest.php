<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Test\Unit\Model\Product;

use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Eav\Model\Entity\Type;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\TestCase;
use Spartrak\DataTransfer\Model\Product\AttributeSetGuard;
use Spartrak\DataTransfer\Model\Product\ColumnSet;

/**
 * @covers \Spartrak\DataTransfer\Model\Product\AttributeSetGuard
 */
class AttributeSetGuardTest extends TestCase
{
    private const MANUFACTURER = 83;

    private const PRICE = 77;

    private const DEFAULT_SET = 4;

    private const PARTS_SET = 9;

    private AttributeSetGuard $guard;

    protected function setUp(): void
    {
        $columnSet = $this->createMock(ColumnSet::class);
        $columnSet->method('forImport')->willReturn([
            'manufacturer' => ['code' => 'manufacturer', 'attribute' => 'manufacturer', 'kind' => 'select', 'label' => 'Manufacturer'],
            'price' => ['code' => 'price', 'attribute' => 'price', 'kind' => 'number', 'label' => 'Price'],
            'category_ids' => ['code' => 'category_ids', 'attribute' => null, 'kind' => 'categories', 'label' => 'Categories'],
        ]);

        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        // 1st: attribute set names; 2nd: the products' stored sets.
        $connection->method('fetchPairs')->willReturnOnConsecutiveCalls(
            [self::DEFAULT_SET => 'Default', self::PARTS_SET => 'Spare Parts'],
            [100 => self::PARTS_SET, 101 => self::DEFAULT_SET]
        );
        // Manufacturer is only in Default; price is in both.
        $connection->method('fetchAll')->willReturn([
            ['attribute_set_id' => self::DEFAULT_SET, 'attribute_id' => self::MANUFACTURER],
            ['attribute_set_id' => self::DEFAULT_SET, 'attribute_id' => self::PRICE],
            ['attribute_set_id' => self::PARTS_SET, 'attribute_id' => self::PRICE],
        ]);

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $eavConfig = $this->createMock(EavConfig::class);
        $eavConfig->method('getAttribute')->willReturnCallback(function (string $entity, string $code) {
            $attribute = $this->createMock(AbstractAttribute::class);
            $attribute->method('getId')->willReturn(['manufacturer' => self::MANUFACTURER, 'price' => self::PRICE][$code] ?? 0);

            return $attribute;
        });
        $type = $this->createMock(Type::class);
        $type->method('getId')->willReturn(4);
        $eavConfig->method('getEntityType')->willReturn($type);

        $this->guard = new AttributeSetGuard($columnSet, $resource, $eavConfig);
    }

    public function testAChangedCellOutsideTheProductsSetIsAnErrorNamingTheSet(): void
    {
        $errors = $this->guard->validate(
            [[5, ['sku' => 'P-100', 'manufacturer' => 'ATRAC', 'price' => '10']]],
            [['manufacturer' => ['', 'ATRAC'], 'price' => ['9', '10']]],
            ['p-100' => 100]
        );

        self::assertCount(1, $errors);
        self::assertStringContainsString('Row 5', $errors[0]);
        self::assertStringContainsString('manufacturer', $errors[0]);
        self::assertStringContainsString('Spare Parts', $errors[0]);
    }

    public function testTheSameCellInASetThatHasTheAttributePasses(): void
    {
        self::assertSame([], $this->guard->validate(
            [[6, ['sku' => 'P-101', 'manufacturer' => 'ATRAC']]],
            [['manufacturer' => ['', 'ATRAC']]],
            ['p-101' => 101]
        ));
    }

    public function testUnchangedCellsAreNotChecked(): void
    {
        self::assertSame([], $this->guard->validate(
            [[5, ['sku' => 'P-100', 'manufacturer' => 'ATRAC', 'price' => '10']]],
            [['price' => ['9', '10']]],
            ['p-100' => 100]
        ));
    }

    public function testANewProductIsCheckedAgainstTheSetItsRowNames(): void
    {
        $errors = $this->guard->validate(
            [[8, ['sku' => 'NEW', 'attribute_set_code' => 'spare parts', 'manufacturer' => 'ATRAC']]],
            [['manufacturer' => ['', 'ATRAC']]],
            []
        );

        self::assertCount(1, $errors);
    }
}
