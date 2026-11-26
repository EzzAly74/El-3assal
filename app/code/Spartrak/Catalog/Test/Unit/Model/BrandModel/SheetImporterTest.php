<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Test\Unit\Model\BrandModel;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Spartrak\Catalog\Api\BrandModelLinksInterface;
use Spartrak\Catalog\Model\BrandModel\ModelOptionCreator;
use Spartrak\Catalog\Model\BrandModel\OptionLabels;
use Spartrak\Catalog\Model\BrandModel\SheetImporter;
use Spartrak\DataTransfer\Model\Xlsx\Reader;

/**
 * @covers \Spartrak\Catalog\Model\BrandModel\SheetImporter
 */
class SheetImporterTest extends TestCase
{
    private const FIAT = 1;

    private const ZETOR = 2;

    private Reader&MockObject $reader;

    private ModelOptionCreator&MockObject $creator;

    private BrandModelLinksInterface&MockObject $links;

    private SheetImporter $importer;

    protected function setUp(): void
    {
        $this->reader = $this->createMock(Reader::class);
        $this->creator = $this->createMock(ModelOptionCreator::class);
        $this->links = $this->createMock(BrandModelLinksInterface::class);

        $labels = $this->createMock(OptionLabels::class);
        $labels->method('find')->willReturnCallback(static fn (string $code, string $label): ?int => [
            'brand' => ['فيات' => self::FIAT, 'زيتور' => self::ZETOR],
            'model' => ['80' => 501],
        ][$code][OptionLabels::normalise($label)] ?? null);
        $labels->method('isAmbiguous')->willReturnCallback(
            static fn (string $code, string $label): bool => $code === 'model' && $label === 'TS'
        );

        $lock = $this->createMock(LockManagerInterface::class);
        $lock->method('lock')->willReturn(true);

        $this->importer = new SheetImporter($this->reader, $labels, $this->creator, $this->links, $lock);
    }

    /**
     * @param array<int, array<int, string>> $rows
     */
    private function sheet(array $rows): void
    {
        $this->reader->method('read')->willReturnCallback(static function () use ($rows): \Generator {
            foreach ($rows as $number => $cells) {
                yield $number + 1 => $cells;
            }
        });
    }

    public function testASharedModelIsLinkedToEveryBrandAndNewModelsAreCreatedOnce(): void
    {
        $this->sheet([
            ['الماركة [brand]', 'الموديل [model]'],
            ['فيات', '80'],
            ['زيتور', '80'],
            ['فيات', '640'],
            ['فيات', '640'],
        ]);
        $this->creator->expects(self::once())->method('create')->with(['640'])->willReturn(['640' => 777]);
        $this->links->expects(self::once())->method('replace')->with([
            self::FIAT => [501, 777],
            self::ZETOR => [501],
        ]);

        $result = $this->importer->import('sheet.xlsx');

        self::assertTrue($result['applied']);
        self::assertSame(3, $result['pairs']);
        self::assertSame(['640'], $result['created']);
    }

    public function testAnUnknownBrandBlocksTheWholeSheetAndNamesTheRow(): void
    {
        $this->sheet([
            ['Brand [brand]', 'Model [model]'],
            ['فيات', '80'],
            ['Dutez', '912'],
        ]);
        $this->creator->expects(self::never())->method('create');
        $this->links->expects(self::never())->method('replace');

        $result = $this->importer->import('sheet.xlsx');

        self::assertFalse($result['applied']);
        self::assertCount(1, $result['errors']);
        self::assertStringContainsString('Row 3', $result['errors'][0]);
    }

    public function testAnAmbiguousModelIsReportedNotGuessed(): void
    {
        $this->sheet([
            ['brand', 'model'],
            ['فيات', 'TS'],
        ]);
        $this->links->expects(self::never())->method('replace');

        self::assertFalse($this->importer->import('sheet.xlsx')['applied']);
    }

    public function testAHeaderWithoutBothColumnsIsRefused(): void
    {
        $this->sheet([
            ['Brand [brand]', 'Something'],
            ['فيات', '80'],
        ]);

        $this->expectException(LocalizedException::class);
        $this->importer->import('sheet.xlsx');
    }

    public function testARowMissingHalfThePairIsAnError(): void
    {
        $this->sheet([
            ['Brand [brand]', 'Model [model]'],
            ['فيات', ''],
        ]);

        $result = $this->importer->import('sheet.xlsx');

        self::assertFalse($result['applied']);
        self::assertStringContainsString('Row 2', $result['errors'][0]);
    }
}
