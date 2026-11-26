<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Homepage\Test\Unit\Model\ResourceModel;

use Magento\Catalog\Model\Indexer\Category\Product\TableMaintainer;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Spartrak\Homepage\Model\ResourceModel\CascadeCategoryIndex;

/**
 * @covers \Spartrak\Homepage\Model\ResourceModel\CascadeCategoryIndex
 */
class CascadeCategoryIndexTest extends TestCase
{
    private AdapterInterface&MockObject $connection;

    /** @var array<int, string> */
    private array $joins = [];

    private CascadeCategoryIndex $index;

    protected function setUp(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('distinct')->willReturnSelf();
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $select->method('join')->willReturnCallback(function (array $name, string $cond) use ($select): Select {
            $this->joins[] = $cond;

            return $select;
        });

        $this->connection = $this->createMock(AdapterInterface::class);
        $this->connection->method('select')->willReturn($select);
        $this->connection->method('quoteInto')->willReturnCallback(
            static fn (string $text, $value): string => str_replace('?', (string) $value, $text)
        );

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($this->connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $tables = $this->createMock(TableMaintainer::class);
        $tables->method('getMainTable')->willReturn('catalog_category_product_index_store1');

        $this->index = new CascadeCategoryIndex($resource, $tables);
    }

    public function testNoFiltersMeansNoQueryAndEveryCandidateKept(): void
    {
        $this->connection->expects(self::never())->method('fetchCol');

        self::assertSame([3, 4], $this->index->filterCategoryIds(1, [3, 4, 3], []));
    }

    public function testEachChosenAttributeJoinsTheEavIndexOnce(): void
    {
        $this->connection->method('fetchCol')->willReturn(['4']);

        self::assertSame([4], $this->index->filterCategoryIds(1, [3, 4], [83 => 5, 42 => 501]));
        self::assertCount(2, $this->joins);
        self::assertStringContainsString('filter0.attribute_id = 83 AND filter0.value = 5', $this->joins[0]);
        self::assertStringContainsString('filter1.attribute_id = 42 AND filter1.value = 501', $this->joins[1]);
    }
}
