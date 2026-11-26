<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Test\Unit\Model\Product;

use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;
use PHPUnit\Framework\TestCase;
use Spartrak\DataTransfer\Model\Product\StatusCell;

/**
 * @covers \Spartrak\DataTransfer\Model\Product\StatusCell
 */
class StatusCellTest extends TestCase
{
    private StatusCell $cell;

    protected function setUp(): void
    {
        $this->cell = new StatusCell(
            $this->createMock(ResourceConnection::class),
            $this->createMock(MetadataPool::class),
            $this->createMock(EavConfig::class)
        );
    }

    /**
     * @dataProvider values
     */
    public function testParse(string $value, ?int $expected): void
    {
        self::assertSame($expected, $this->cell->parse($value));
    }

    /**
     * @return array<string, array{0: string, 1: int|null}>
     */
    public static function values(): array
    {
        return [
            'number enabled' => ['1', 1],
            'number disabled' => ['2', 2],
            'excel float' => ['1.0', 1],
            'label from an older sheet' => ['Enabled', 1],
            'label, any case and spacing' => ['  disabled ', 2],
            'yes' => ['Yes', 1],
            'no' => ['no', 2],
            'zero is not a status' => ['0', null],
            'garbage' => ['maybe', null],
            'clear marker' => ['__EMPTY__VALUE__', null],
        ];
    }
}
