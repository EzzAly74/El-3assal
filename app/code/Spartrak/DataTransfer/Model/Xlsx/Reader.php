<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Xlsx;

use Magento\Framework\Exception\LocalizedException;

/**
 * Reads the first worksheet of an .xlsx as rows of strings. No library — see
 * Writer for why.
 *
 * Handles what Excel (and LibreOffice / Google Sheets "download as .xlsx")
 * actually write after an admin edits a sheet:
 *   - shared strings (`t="s"`), including rich-text runs, which is how Excel
 *     re-saves EVERY text cell, Arabic included;
 *   - inline strings (`t="inlineStr"`), which is how Writer saves them;
 *   - formula results (`t="str"`), booleans, and plain numbers;
 *   - sparse rows: a cell carries its own reference (`r="D7"`), so a blank
 *     cell is simply absent and the value is placed by its column letters,
 *     never by its position in the row.
 *
 * Numbers come back exactly as stored (e.g. "850.5"); dates typed by the admin
 * come back as Excel serial numbers and are converted by the caller, which
 * knows which columns are dates.
 *
 * SAFETY. The archive is size-checked before anything is unpacked (a zip bomb
 * inflates on read, not on upload), the XML is parsed with network access
 * off, and the row count is capped.
 */
class Reader
{
    /** Uncompressed ceiling for any one part — far above a 50k-row catalogue. */
    private const MAX_PART_BYTES = 200 * 1024 * 1024;

    /** Rows past this are refused rather than half-imported. */
    public const MAX_ROWS = 50000;

    /**
     * @return \Generator<int, array<int, string>> 1-based row number => cells by 0-based column
     * @throws LocalizedException
     */
    public function read(string $path): \Generator
    {
        $zip = new \ZipArchive();

        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new LocalizedException(__('This file is not a valid Excel (.xlsx) workbook.'));
        }

        try {
            $sheetPart = $this->firstSheetPart($zip);
            $shared = $this->sharedStrings($zip);
            $sheetXml = $this->readPart($zip, $sheetPart);
        } finally {
            $zip->close();
        }

        $reader = new \XMLReader();

        if (!$reader->XML($sheetXml, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT)) {
            throw new LocalizedException(__('This file is not a valid Excel (.xlsx) workbook.'));
        }

        $rows = 0;

        while ($reader->read()) {
            if ($reader->nodeType !== \XMLReader::ELEMENT || $reader->localName !== 'row') {
                continue;
            }

            if (++$rows > self::MAX_ROWS) {
                throw new LocalizedException(
                    __('The sheet has more than %1 rows. Split it into smaller files.', self::MAX_ROWS)
                );
            }

            $rowNumber = (int) $reader->getAttribute('r') ?: $rows;
            $row = $this->readRow($reader->readOuterXml(), $shared);

            yield $rowNumber => $row;
        }

        $reader->close();
    }

    /**
     * @param array<int, string> $shared
     * @return array<int, string>
     */
    private function readRow(string $rowXml, array $shared): array
    {
        $row = new \SimpleXMLElement($rowXml, LIBXML_NONET);
        $cells = [];
        $position = 0;

        foreach ($row->c as $cell) {
            $reference = (string) $cell['r'];
            $column = $reference !== '' ? self::columnIndex($reference) : $position;
            $position = $column + 1;
            $cells[$column] = $this->cellValue($cell, $shared);
        }

        if ($cells === []) {
            return [];
        }

        // Dense, so the caller can index by column without isset() on every read.
        $dense = array_fill(0, max(array_keys($cells)) + 1, '');

        return array_replace($dense, $cells);
    }

    /**
     * @param array<int, string> $shared
     */
    private function cellValue(\SimpleXMLElement $cell, array $shared): string
    {
        $type = (string) $cell['t'];

        switch ($type) {
            case 's':
                return $shared[(int) $cell->v] ?? '';
            case 'inlineStr':
                return $this->richText($cell->is);
            case 'b':
                return ((string) $cell->v) === '1' ? '1' : '0';
            default:
                // 'n' (or no type), 'str' (a formula's cached result), 'e' (an
                // error such as #N/A, read as its text).
                return trim((string) $cell->v);
        }
    }

    /**
     * Text from an <is> or <si>: a plain <t>, or rich-text runs <r><t/></r>
     * concatenated. Phonetic runs (<rPh>) are East-Asian readings and skipped.
     */
    private function richText(?\SimpleXMLElement $node): string
    {
        if ($node === null) {
            return '';
        }

        if (isset($node->t)) {
            return (string) $node->t;
        }

        $text = '';

        foreach ($node->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    /**
     * @return array<int, string>
     */
    private function sharedStrings(\ZipArchive $zip): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }

        $reader = new \XMLReader();
        $reader->XML($this->readPart($zip, 'xl/sharedStrings.xml'), 'UTF-8', LIBXML_NONET | LIBXML_COMPACT);
        $strings = [];

        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::ELEMENT && $reader->localName === 'si') {
                $strings[] = $this->richText(new \SimpleXMLElement($reader->readOuterXml(), LIBXML_NONET));
            }
        }

        $reader->close();

        return $strings;
    }

    /**
     * The first sheet in TAB order, resolved through the workbook's
     * relationships rather than assumed to be sheet1.xml — a workbook whose
     * sheets were reordered or renamed keeps its own numbering.
     */
    private function firstSheetPart(\ZipArchive $zip): string
    {
        $workbook = new \SimpleXMLElement($this->readPart($zip, 'xl/workbook.xml'), LIBXML_NONET);
        $sheet = $workbook->sheets->sheet[0] ?? null;

        if ($sheet === null) {
            throw new LocalizedException(__('The workbook has no sheets.'));
        }

        $relationId = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')->id;
        $rels = new \SimpleXMLElement($this->readPart($zip, 'xl/_rels/workbook.xml.rels'), LIBXML_NONET);

        foreach ($rels->Relationship as $relationship) {
            if ((string) $relationship['Id'] === $relationId) {
                $target = ltrim((string) $relationship['Target'], '/');

                return str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private function readPart(\ZipArchive $zip, string $name): string
    {
        $stat = $zip->statName($name);

        if ($stat === false) {
            throw new LocalizedException(__('This file is not a valid Excel (.xlsx) workbook.'));
        }

        if ($stat['size'] > self::MAX_PART_BYTES) {
            throw new LocalizedException(__('The workbook is too large to import.'));
        }

        $content = $zip->getFromName($name);

        if ($content === false) {
            throw new LocalizedException(__('This file is not a valid Excel (.xlsx) workbook.'));
        }

        return $content;
    }

    /**
     * "D7" => 3, "AA12" => 26.
     */
    public static function columnIndex(string $reference): int
    {
        $index = 0;
        $length = strlen($reference);

        for ($i = 0; $i < $length; $i++) {
            $char = ord($reference[$i]);

            if ($char < 65 || $char > 90) {
                break;
            }

            $index = $index * 26 + ($char - 64);
        }

        return max(0, $index - 1);
    }
}
