<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Xlsx;

use Magento\Framework\Exception\LocalizedException;

/**
 * A single-sheet .xlsx writer with no third-party library.
 *
 * ===========================================================================
 * WHY NOT A SPREADSHEET LIBRARY
 * ===========================================================================
 * None is installed, and adding one means a vendor/ change (CLAUDE.md §2).
 * An .xlsx is a zip of a handful of XML parts; for a flat table of strings,
 * numbers and a bold header, the format needs nothing PHP does not ship with
 * (ZipArchive, XMLWriter).
 *
 * ===========================================================================
 * ARABIC
 * ===========================================================================
 *   - Every part is UTF-8 XML, which Excel reads as UTF-8 unconditionally —
 *     the failure CSV has (Arabic turned to mojibake without a BOM) cannot
 *     happen here.
 *   - `rightToLeft` sets the sheet view itself to RTL, so column A opens on
 *     the right as an Arabic-reading admin expects.
 *   - Strings are written as INLINE strings, never as formulas, so a value
 *     beginning with "=" is text (no spreadsheet-formula injection from
 *     product or customer data).
 *
 * ===========================================================================
 * MEMORY
 * ===========================================================================
 * The sheet XML is streamed to a temp file row by row and zipped at close():
 * the writer never holds the table, so ten thousand orders cost what ten do.
 */
class Writer
{
    private ?\XMLWriter $xml = null;
    private string $sheetPath = '';
    private string $targetPath = '';
    private string $sheetName = 'Sheet1';
    private bool $rightToLeft = false;
    private int $rowNumber = 0;
    private int $columnCount = 0;

    /** @var array<string, string> cell reference => URL */
    private array $links = [];

    /**
     * @param string $targetPath absolute path of the .xlsx to create
     * @param string $sheetName shown on the sheet tab (31 chars max, Excel's limit)
     * @param bool $rightToLeft open the sheet right-to-left (Arabic admins)
     */
    public function open(string $targetPath, string $sheetName, bool $rightToLeft): void
    {
        $this->targetPath = $targetPath;
        $this->sheetName = $this->sanitizeSheetName($sheetName);
        $this->rightToLeft = $rightToLeft;
        $this->rowNumber = 0;
        $this->columnCount = 0;
        $this->links = [];
        $this->sheetPath = $targetPath . '.sheet.xml';

        $xml = new \XMLWriter();

        if (!$xml->openUri($this->sheetPath)) {
            throw new LocalizedException(__('The export file could not be created.'));
        }

        $xml->startDocument('1.0', 'UTF-8', 'yes');
        $xml->startElement('worksheet');
        $xml->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $xml->writeAttribute('xmlns:r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $xml->startElement('sheetViews');
        $xml->startElement('sheetView');
        $xml->writeAttribute('workbookViewId', '0');

        if ($rightToLeft) {
            $xml->writeAttribute('rightToLeft', '1');
        }

        // The header row stays visible while scrolling a long sheet.
        $xml->startElement('pane');
        $xml->writeAttribute('ySplit', '1');
        $xml->writeAttribute('topLeftCell', 'A2');
        $xml->writeAttribute('activePane', 'bottomLeft');
        $xml->writeAttribute('state', 'frozen');
        $xml->endElement();
        $xml->endElement();
        $xml->endElement();
        $xml->startElement('sheetData');

        $this->xml = $xml;
    }

    /**
     * Appends one row. A PHP int/float becomes a number cell, a string an
     * inline-string cell, null an empty cell. The caller decides the type —
     * a SKU or a phone number of digits must be passed as a string, or Excel
     * would show it as 1.25E+15.
     *
     * A cell given a link opens it when clicked (a product photo, say); its
     * value stays the text written, so reading the sheet back is unchanged.
     *
     * @param array<int, string|int|float|null> $values
     * @param array<int, string> $links column index => http(s) URL
     */
    public function writeRow(array $values, bool $isHeader = false, array $links = []): void
    {
        if ($this->xml === null) {
            throw new LocalizedException(__('The export file is not open.'));
        }

        $this->rowNumber++;
        $this->columnCount = max($this->columnCount, count($values));

        $xml = $this->xml;
        $xml->startElement('row');
        $xml->writeAttribute('r', (string) $this->rowNumber);

        $column = 0;

        foreach ($values as $index => $value) {
            $reference = self::columnLetters($column++) . $this->rowNumber;

            if ($value === null || $value === '') {
                continue;
            }

            $xml->startElement('c');
            $xml->writeAttribute('r', $reference);
            $link = $links[$index] ?? null;

            if ($isHeader) {
                $xml->writeAttribute('s', '1');
            } elseif ($link !== null && preg_match('#^https?://#i', $link) === 1) {
                $xml->writeAttribute('s', '2');
                $this->links[$reference] = $link;
            }

            if (is_int($value) || is_float($value)) {
                $xml->writeElement('v', $this->formatNumber($value));
            } else {
                $xml->writeAttribute('t', 'inlineStr');
                $xml->startElement('is');
                $xml->startElement('t');
                $xml->writeAttribute('xml:space', 'preserve');
                $xml->text($this->cleanText((string) $value));
                $xml->endElement();
                $xml->endElement();
            }

            $xml->endElement();
        }

        $xml->endElement();

        // Bounded memory: hand the buffer to the file every few hundred rows.
        if ($this->rowNumber % 500 === 0) {
            $xml->flush();
        }
    }

    /**
     * Finishes the sheet and assembles the .xlsx at the target path.
     */
    public function close(): void
    {
        if ($this->xml === null) {
            return;
        }

        $this->xml->endElement();

        if ($this->columnCount > 0) {
            // Excel's auto-filter on the header row, the first thing an admin
            // reaches for in a long product or order list.
            $this->xml->startElement('autoFilter');
            $this->xml->writeAttribute(
                'ref',
                'A1:' . self::columnLetters($this->columnCount - 1) . max(1, $this->rowNumber)
            );
            $this->xml->endElement();
        }

        if ($this->links !== []) {
            // After autoFilter: the order the worksheet schema requires.
            $this->xml->startElement('hyperlinks');
            $n = 0;

            foreach (array_keys($this->links) as $reference) {
                $this->xml->startElement('hyperlink');
                $this->xml->writeAttribute('ref', $reference);
                $this->xml->writeAttribute('r:id', 'rIdL' . ++$n);
                $this->xml->endElement();
            }

            $this->xml->endElement();
        }

        $this->xml->endElement();
        $this->xml->endDocument();
        $this->xml->flush();
        $this->xml = null;

        $zip = new \ZipArchive();

        if ($zip->open($this->targetPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            $this->removeSheet();

            throw new LocalizedException(__('The export file could not be created.'));
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypes());
        $zip->addFromString('_rels/.rels', $this->rootRels());
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels());
        $zip->addFromString('xl/styles.xml', $this->styles());
        $zip->addFile($this->sheetPath, 'xl/worksheets/sheet1.xml');

        if ($this->links !== []) {
            $zip->addFromString('xl/worksheets/_rels/sheet1.xml.rels', $this->sheetRels());
        }

        $zip->close();
        $this->links = [];

        $this->removeSheet();
    }

    /**
     * 0 => A, 25 => Z, 26 => AA.
     */
    public static function columnLetters(int $index): string
    {
        $letters = '';

        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $letters = chr(65 + (($index - 1) % 26)) . $letters;
        }

        return $letters;
    }

    private function formatNumber(int|float $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        // Plain decimal notation, never 1.0E-5, and no float noise.
        return rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
    }

    /**
     * Removes the control characters XML 1.0 cannot carry (they would make
     * Excel reject the whole file), keeping tab and both newlines.
     */
    private function cleanText(string $value): string
    {
        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value);
    }

    private function sanitizeSheetName(string $name): string
    {
        $name = trim((string) preg_replace('/[\[\]\*\?\/\\\\:]/u', ' ', $name));

        return $name === '' ? 'Sheet1' : mb_substr($name, 0, 31);
    }

    private function removeSheet(): void
    {
        if ($this->sheetPath !== '' && is_file($this->sheetPath)) {
            unlink($this->sheetPath);
        }
    }

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml"'
            . ' ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml"'
            . ' ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml"'
            . ' ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1"'
            . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument"'
            . ' Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function workbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . htmlspecialchars($this->sheetName, ENT_XML1 | ENT_QUOTES, 'UTF-8')
            . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private function workbookRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1"'
            . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"'
            . ' Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2"'
            . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles"'
            . ' Target="styles.xml"/>'
            . '</Relationships>';
    }

    /**
     * The cell links: external targets, one relationship each.
     */
    private function sheetRels(): string
    {
        $rels = '';
        $n = 0;

        foreach ($this->links as $url) {
            $rels .= '<Relationship Id="rIdL' . ++$n . '"'
                . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink"'
                . ' Target="' . htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '" TargetMode="External"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $rels . '</Relationships>';
    }

    /**
     * Three cell styles: 0 the default, 1 the bold header, 2 a link (blue, underlined).
     */
    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '<font><u/><sz val="11"/><color rgb="FF0563C1"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }
}
