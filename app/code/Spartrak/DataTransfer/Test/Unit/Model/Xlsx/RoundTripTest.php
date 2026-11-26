<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Test\Unit\Model\Xlsx;

use PHPUnit\Framework\TestCase;
use Spartrak\DataTransfer\Model\Xlsx\Reader;
use Spartrak\DataTransfer\Model\Xlsx\Writer;

/**
 * @covers \Spartrak\DataTransfer\Model\Xlsx\Writer
 * @covers \Spartrak\DataTransfer\Model\Xlsx\Reader
 */
class RoundTripTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/spartrak_xlsx_' . uniqid('', true) . '.xlsx';
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    public function testArabicTextNumbersAndBlanksSurviveTheRoundTrip(): void
    {
        $writer = new Writer();
        $writer->open($this->path, 'المنتجات', true);
        $writer->writeRow(['الكود [sku]', 'اسم المنتج [name]', 'السعر [price]', 'الوصف [description]'], true);
        $writer->writeRow(['0012500', 'بستم فيات 100 مم', 850.5, null]);
        $writer->writeRow(['SP-8501', "طلمبة زيت\nسطر ثاني", 1200, '=HYPERLINK("x")']);
        $writer->close();

        $rows = iterator_to_array((new Reader())->read($this->path));

        self::assertSame(['الكود [sku]', 'اسم المنتج [name]', 'السعر [price]', 'الوصف [description]'], $rows[1]);
        // A numeric-looking SKU stays text, leading zeros intact.
        self::assertSame(['0012500', 'بستم فيات 100 مم', '850.5'], $rows[2]);
        // Newlines kept; a leading "=" is text, never a formula.
        self::assertSame(['SP-8501', "طلمبة زيت\nسطر ثاني", '1200', '=HYPERLINK("x")'], $rows[3]);
    }

    public function testTheSheetIsMarkedRightToLeftWithAFrozenHeader(): void
    {
        $writer = new Writer();
        $writer->open($this->path, 'Products', true);
        $writer->writeRow(['a'], true);
        $writer->close();

        $zip = new \ZipArchive();
        $zip->open($this->path);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        self::assertStringContainsString('rightToLeft="1"', $sheet);
        self::assertStringContainsString('state="frozen"', $sheet);
    }

    public function testALinkedCellOpensItsUrlAndReadsBackAsItsText(): void
    {
        $writer = new Writer();
        $writer->open($this->path, 'Products', true);
        $writer->writeRow(['SKU [sku]', 'Main image [base_image]'], true);
        $writer->writeRow(['0001', 'oil-cooler.webp'], false, [1 => 'https://store.test/media/catalog/product/o/i/oil-cooler.webp?a=1&b=2']);
        // Only http(s): anything else is written as plain text, never a link.
        $writer->writeRow(['0002', 'x.webp'], false, [1 => 'javascript:alert(1)']);
        $writer->close();

        $zip = new \ZipArchive();
        $zip->open($this->path);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $rels = (string) $zip->getFromName('xl/worksheets/_rels/sheet1.xml.rels');
        $zip->close();

        self::assertStringContainsString('<hyperlink ref="B2" r:id="rIdL1"/>', $sheet);
        self::assertStringNotContainsString('ref="B3"', $sheet);
        self::assertStringContainsString('Target="https://store.test/media/catalog/product/o/i/oil-cooler.webp?a=1&amp;b=2" TargetMode="External"', $rels);
        self::assertStringNotContainsString('javascript', $rels);
        // Valid XML both, or Excel refuses the file.
        self::assertNotFalse(simplexml_load_string($sheet));
        self::assertNotFalse(simplexml_load_string($rels));

        $rows = iterator_to_array((new Reader())->read($this->path));
        self::assertSame(['0001', 'oil-cooler.webp'], $rows[2]);
    }

    /**
     * What Excel writes after an admin edits and saves: shared strings with
     * rich-text runs, cells addressed by reference with gaps, a number.
     */
    public function testAnExcelSavedWorkbookWithSharedStringsAndGapsIsRead(): void
    {
        $zip = new \ZipArchive();
        $zip->open($this->path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="ورقة1" sheetId="1" r:id="rId7"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId7" Type="worksheet" Target="worksheets/sheet3.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8"?>'
            . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<si><t>sku</t></si><si><r><t>اسم </t></r><r><t>المنتج</t></r></si><si><t>شنبر</t></si></sst>');
        $zip->addFromString('xl/worksheets/sheet3.xml', '<?xml version="1.0" encoding="UTF-8"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            . '<row r="1"><c r="A1" t="s"><v>0</v></c><c r="C1" t="s"><v>1</v></c></row>'
            . '<row r="4"><c r="A4"><v>42</v></c><c r="C4" t="s"><v>2</v></c><c r="D4" t="b"><v>1</v></c></row>'
            . '</sheetData></worksheet>');
        $zip->close();

        $rows = iterator_to_array((new Reader())->read($this->path));

        self::assertSame([1 => ['sku', '', 'اسم المنتج'], 4 => ['42', '', 'شنبر', '1']], $rows);
    }

    public function testColumnLettersAndIndexesAgree(): void
    {
        foreach ([0 => 'A', 25 => 'Z', 26 => 'AA', 51 => 'AZ', 701 => 'ZZ', 702 => 'AAA'] as $index => $letters) {
            self::assertSame($letters, Writer::columnLetters($index));
            self::assertSame($index, Reader::columnIndex($letters . '12'));
        }
    }
}
