<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Test\Unit\Model\Admin;

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Spartrak\B2bPricing\Model\Price\GroupPriceList;
use Spartrak\DataTransfer\Model\Xlsx\Reader;
use Spartrak\DataTransfer\Model\Xlsx\Writer;
use Spartrak\Rfq\Model\Admin\SheetImport;
use Spartrak\Rfq\Model\Number;
use Spartrak\Rfq\Model\QuoteMath;

/**
 * A real .xlsx (DataTransfer's Writer) through the real reader, number parser
 * and QuoteMath; only the catalogue lookup is stubbed.
 *
 * @covers \Spartrak\Rfq\Model\Admin\SheetImport
 */
class SheetImportTest extends TestCase
{
    private const GROUP = 12;
    private const STORE = 2;

    private string $path;

    /** @var string[] */
    private array $askedFor = [];

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/spartrak_rfq_sheet_' . uniqid('', true) . '.xlsx';
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    public function testAnArabicSheetIsPricedForTheAccount(): void
    {
        $this->sheet([
            ['طلب عرض سعر — شركة النيل'],
            [],
            ['م', 'كود الصنف', 'الوصف', 'الكمية:', 'السعر'],
            ['1', 'SP-500', 'بستم', '٢٥', '999'],
            ['2', 'sp-noprice', '', '3', ''],
            ['3', 'MISSING-1', 'طلمبة', '2', ''],
        ]);

        $result = $this->import([
            'sp-500' => ['product_id' => 5, 'sku' => 'SP-500', 'name' => 'Piston', 'original' => 500.0, 'final' => 350.0],
            'sp-noprice' => ['product_id' => 6, 'sku' => 'SP-NOPRICE', 'name' => 'Kit', 'original' => null, 'final' => null],
        ]);

        self::assertSame(['SP-500', 'sp-noprice', 'MISSING-1'], $this->askedFor);
        self::assertSame(['priced' => 1, 'unpriced' => 1, 'unknown' => 1, 'skipped' => 0], $result['counts']);

        [$priced, $unpriced, $unknown] = $result['lines'];

        // The sheet's own "السعر" column is ignored: the account price wins.
        self::assertSame('SP-500', $priced['sku']);
        self::assertSame('بستم', $priced['name']);
        self::assertSame('25', $priced['qty']);
        self::assertSame('500', $priced['original_price']);
        self::assertSame('30', $priced['discount_percent']);
        self::assertTrue($priced['is_available']);

        // Catalogue SKU casing and name are used when the sheet has none.
        self::assertSame('SP-NOPRICE', $unpriced['sku']);
        self::assertSame('Kit', $unpriced['name']);
        self::assertFalse($unpriced['is_available']);
        self::assertSame('', $unpriced['original_price']);

        self::assertSame('MISSING-1', $unknown['sku']);
        self::assertFalse($unknown['is_available']);
        self::assertNotSame('', $unknown['note']);
    }

    public function testAnEnglishSheetKeyedByPartNumber(): void
    {
        $this->sheet([
            ['Part No.', 'Description', 'QTY'],
            ['SP-500', '', '4'],
        ]);

        $result = $this->import([
            'sp-500' => ['product_id' => 5, 'sku' => 'SP-500', 'name' => 'Piston', 'original' => 500.0, 'final' => 500.0],
        ]);

        $line = $result['lines'][0];
        self::assertSame('SP-500', $line['part_number']);
        self::assertSame('SP-500', $line['sku']);
        self::assertSame('Piston', $line['name']);
        // No reduction for this account: no discount, not a "0".
        self::assertSame('', $line['discount_percent']);
    }

    public function testBadQuantitiesAreSkippedAndReported(): void
    {
        $this->sheet([
            ['SKU', 'Qty'],
            ['SP-500', 'abc'],
            ['SP-500', '0'],
            ['', '5'],
            ['SP-500', '1'],
        ]);

        $result = $this->import([
            'sp-500' => ['product_id' => 5, 'sku' => 'SP-500', 'name' => 'Piston', 'original' => 500.0, 'final' => 350.0],
        ]);

        self::assertCount(1, $result['lines']);
        self::assertSame(3, $result['counts']['skipped']);
        self::assertCount(3, $result['warnings']);
    }

    public function testASheetWithoutAHeaderIsRefused(): void
    {
        $this->sheet([
            ['SP-500', '4'],
        ]);

        $this->expectException(LocalizedException::class);
        $this->import([]);
    }

    /**
     * @param array<int, array<int, string>> $rows
     */
    private function sheet(array $rows): void
    {
        $writer = new Writer();
        $writer->open($this->path, 'Sheet1', true);

        foreach ($rows as $row) {
            $writer->writeRow($row === [] ? [''] : $row);
        }

        $writer->close();
    }

    /**
     * @param array<string, array<string, mixed>> $catalogue
     * @return array<string, mixed>
     */
    private function import(array $catalogue): array
    {
        $priceList = $this->createMock(GroupPriceList::class);
        $priceList->method('forSkus')->willReturnCallback(
            function (array $skus, int $group, int $store) use ($catalogue): array {
                self::assertSame(self::GROUP, $group);
                self::assertSame(self::STORE, $store);
                $this->askedFor = $skus;

                return $catalogue;
            }
        );

        $import = new SheetImport(new Reader(), $priceList, new QuoteMath(), new Number());

        return $import->import($this->path, self::GROUP, self::STORE);
    }
}
