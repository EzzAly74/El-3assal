<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Homepage\Test\Unit\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Spartrak\Homepage\Model\ResourceModel\CascadeModelIndex;

/**
 * @covers \Spartrak\Homepage\Model\ResourceModel\CascadeModelIndex
 */
class CascadeModelIndexTest extends TestCase
{
    private Select&MockObject $select;

    /** @var array<int, array{string, mixed}> */
    private array $joins = [];

    /** @var array<int, array{string, mixed}> */
    private array $wheres = [];

    private CascadeModelIndex $index;

    protected function setUp(): void
    {
        $this->select = $this->createMock(Select::class);
        $this->select->method('distinct')->willReturnSelf();
        $this->select->method('from')->willReturnSelf();
        $this->select->method('join')->willReturnCallback(function (array $name, string $cond): Select {
            $this->joins[] = [key($name), current($name)];

            return $this->select;
        });
        $this->select->method('where')->willReturnCallback(function (string $cond, $value = null): Select {
            $this->wheres[] = [$cond, $value];

            return $this->select;
        });

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($this->select);
        $connection->method('fetchCol')->willReturn(['7', '9']);

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $this->index = new CascadeModelIndex($resource);
    }

    public function testWithNothingChosenItReadsTheWholeStoreWithoutJoins(): void
    {
        self::assertSame([7, 9], $this->index->getOptionIds(1, 42, 0, 0));
        self::assertSame([], $this->joins);
        self::assertSame([['model.attribute_id = ?', 42], ['model.store_id = ?', 1]], $this->wheres);
    }

    public function testABrandJoinsTheEavIndexOnTheBrandOption(): void
    {
        $this->index->getOptionIds(1, 42, 83, 5);

        self::assertSame([['brand', 'catalog_product_index_eav']], $this->joins);
        self::assertContains(['brand.attribute_id = ?', 83], $this->wheres);
        self::assertContains(['brand.value = ?', 5], $this->wheres);
    }

    public function testTheBrandsLinkedModelsRestrictTheModelValues(): void
    {
        $this->index->getOptionIds(1, 42, 83, 5, [11, '12']);

        self::assertContains(['model.value IN (?)', [11, 12]], $this->wheres);
    }

    public function testNoLinkedModelsMeansNoRestriction(): void
    {
        $this->index->getOptionIds(1, 42, 83, 5, []);

        self::assertSame([], array_filter($this->wheres, static fn (array $w): bool => $w[0] === 'model.value IN (?)'));
    }

    public function testABrandWithoutItsAttributeIdIsIgnoredRatherThanMatchingAttributeZero(): void
    {
        $this->index->getOptionIds(1, 42, 0, 5);

        self::assertSame([], $this->joins);
    }
}
