<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\Admin;

use Magento\Framework\Exception\LocalizedException;
use Spartrak\B2bPricing\Model\Price\GroupPriceList;
use Spartrak\DataTransfer\Model\Xlsx\Reader;
use Spartrak\Rfq\Model\Number;
use Spartrak\Rfq\Model\QuoteMath;

/**
 * B2B › Quotations › a request › «Import parts from Excel»: turns a sheet of
 * parts into quotation lines priced for the requesting account.
 *
 * WHAT IT READS
 * =============
 * The first worksheet of an .xlsx (Spartrak_DataTransfer's reader: no library,
 * zip-bomb and row caps, XML without network access). The header row is
 * FOUND, not assumed — customers send their own sheets — by looking in the
 * first rows for a quantity column next to a SKU or part-number column, in
 * Arabic or English ("الكمية" / "Qty", "كود الصنف" / "SKU", "رقم القطعة" /
 * "Part number", "الوصف" / "Description"…). Columns it does not know are
 * ignored. The sheet's own prices, if any, are deliberately ignored too: the
 * price of a line is the account's price, not whatever a sheet says.
 *
 * WHAT A LINE COSTS
 * =================
 * Exactly what the account would pay in the cart — its audience price
 * (company / distributor), its tier percentage and the tier's exclusions,
 * against the single list price — from Spartrak_B2bPricing's
 * GroupPriceList, which runs the same Projector rule the storefront and the
 * cart run. One collection query for the whole sheet, not one per line.
 *
 * A line stores an original price and a discount percentage (the customer
 * sees the original struck and the net beside it), so the line gets:
 *
 *   original_price   = the list price
 *   discount_percent = QuoteMath::discountFor(list, account price), the
 *                      percentage that reproduces the account price TO THE
 *                      PIASTRE when Model\Admin\Pricing recalculates on save
 *
 * Nothing is saved here. The lines go back to the edit page, which puts them
 * in the table for the sales team to review, change and save as usual — so
 * every rule of Pricing::save() (and its validation) still applies.
 */
class SheetImport
{
    /** More lines than this is not a quotation an admin can review on one page. */
    public const MAX_LINES = 1000;

    /** How far down the header row may sit (titles, logos, a date line…). */
    private const HEADER_SCAN_ROWS = 20;

    private const SKU = 'sku';
    private const PART_NUMBER = 'part_number';
    private const NAME = 'name';
    private const QTY = 'qty';

    /**
     * Header spellings, already normalised (see normalise()).
     */
    private const HEADERS = [
        self::SKU => [
            'sku', 'code', 'item code', 'product code', 'item no', 'item number',
            'كود', 'الكود', 'كود الصنف', 'كود المنتج', 'كود القطعه', 'رمز الصنف', 'رمز المنتج',
        ],
        self::PART_NUMBER => [
            'part number', 'part no', 'partno', 'part', 'pn', 'p n', 'oem', 'oem number', 'oem no', 'reference',
            // Not a bare «رقم»: in Arabic sheets that is usually the row counter.
            'رقم القطعه', 'رقم الجزء', 'رقم الصنف', 'رقم oem',
        ],
        self::NAME => [
            'description', 'desc', 'name', 'item name', 'product', 'product name', 'part name',
            'الوصف', 'وصف', 'وصف الصنف', 'الاسم', 'اسم الصنف', 'الصنف', 'اسم المنتج', 'المنتج',
            'البيان', 'اسم القطعه', 'القطعه',
        ],
        self::QTY => [
            'qty', 'quantity', 'qnty', 'qte', 'pcs', 'units',
            'الكميه', 'كميه', 'الكميه المطلوبه', 'العدد', 'عدد',
        ],
    ];

    public function __construct(
        private readonly Reader $reader,
        private readonly GroupPriceList $priceList,
        private readonly QuoteMath $math,
        private readonly Number $number
    ) {
    }

    /**
     * @return array{
     *     lines: list<array{part_number: string, sku: string, name: string, qty: string,
     *                       original_price: string, discount_percent: string, is_available: bool,
     *                       note: string}>,
     *     warnings: list<string>,
     *     counts: array{priced: int, unpriced: int, unknown: int, skipped: int}
     * }
     * @throws LocalizedException when the file is unreadable or has no recognisable header
     */
    public function import(string $path, int $customerGroupId, int $storeId): array
    {
        [$rows, $warnings, $skipped] = $this->readRows($path);

        $keys = array_map(
            static fn (array $row): string => $row[self::SKU] !== '' ? $row[self::SKU] : $row[self::PART_NUMBER],
            $rows
        );
        $catalogue = $this->priceList->forSkus($keys, $customerGroupId, $storeId);

        $lines = [];
        $counts = ['priced' => 0, 'unpriced' => 0, 'unknown' => 0, 'skipped' => $skipped];

        foreach ($rows as $index => $row) {
            $key = $keys[$index];
            $product = $catalogue[mb_strtolower($key)] ?? null;
            $line = [
                'part_number' => mb_substr($row[self::PART_NUMBER], 0, 64),
                'sku' => mb_substr($product['sku'] ?? $row[self::SKU], 0, 64),
                'name' => mb_substr($row[self::NAME] !== '' ? $row[self::NAME] : ($product['name'] ?? $key), 0, 255),
                'qty' => $this->plain($row[self::QTY]),
                'original_price' => '',
                'discount_percent' => '',
                'is_available' => false,
                'note' => '',
            ];

            if ($product === null) {
                $counts['unknown']++;
                $line['note'] = (string) __('Not in the catalogue: this part cannot go to the cart.');
            } elseif ($product['original'] === null || $product['final'] === null) {
                $counts['unpriced']++;
                $line['note'] = (string) __('This product has no price of its own in the catalogue. Price it by hand.');
            } else {
                $counts['priced']++;
                $discount = $this->math->discountFor($product['original'], $product['final']);
                $line['original_price'] = $this->plain($product['original']);
                $line['discount_percent'] = $discount['percent'] > 0.0 ? $this->plain($discount['percent']) : '';
                $line['is_available'] = true;

                if (!$discount['exact']) {
                    $line['note'] = (string) __(
                        'The account price %1 cannot be expressed exactly as a discount on %2; check the net price after saving.',
                        $this->plain($product['final']),
                        $this->plain($product['original'])
                    );
                }
            }

            $lines[] = $line;
        }

        return ['lines' => $lines, 'warnings' => $warnings, 'counts' => $counts];
    }

    /**
     * @return array{0: list<array<string, string>>, 1: list<string>, 2: int} rows, warnings, skipped count
     * @throws LocalizedException
     */
    private function readRows(string $path): array
    {
        $columns = null;
        $rows = [];
        $warnings = [];
        $skipped = 0;

        foreach ($this->reader->read($path) as $rowNumber => $cells) {
            if ($columns === null) {
                if ($rowNumber > self::HEADER_SCAN_ROWS) {
                    break;
                }

                $columns = $this->headerColumns($cells);

                continue;
            }

            $row = [];
            foreach ([self::SKU, self::PART_NUMBER, self::NAME, self::QTY] as $field) {
                $row[$field] = isset($columns[$field])
                    ? trim(strip_tags((string) ($cells[$columns[$field]] ?? '')))
                    : '';
            }

            if ($row[self::SKU] === '' && $row[self::PART_NUMBER] === '') {
                // A blank line, a subtotal or a note under the table.
                if ($row[self::NAME] !== '' || $row[self::QTY] !== '') {
                    $skipped++;
                    $warnings[] = (string) __('Row %1 has no SKU or part number, so it was skipped.', $rowNumber);
                }

                continue;
            }

            try {
                $qty = $this->number->parse($row[self::QTY]);
            } catch (LocalizedException) {
                $qty = null;
            }

            if ($qty === null || $qty <= 0) {
                $skipped++;
                $warnings[] = (string) __(
                    'Row %1 (%2): the quantity "%3" is not a number above zero, so it was skipped.',
                    $rowNumber,
                    $row[self::SKU] !== '' ? $row[self::SKU] : $row[self::PART_NUMBER],
                    $row[self::QTY]
                );

                continue;
            }

            if (count($rows) >= self::MAX_LINES) {
                throw new LocalizedException(
                    __('The sheet has more than %1 parts. Split it into smaller sheets.', self::MAX_LINES)
                );
            }

            $row[self::QTY] = (string) $qty;
            $rows[] = $row;
        }

        if ($columns === null) {
            throw new LocalizedException(__(
                'No header row was found. The sheet needs a quantity column (Qty / الكمية) and a SKU (SKU / كود الصنف) or part number (Part number / رقم القطعة) column; a description column (Description / الوصف) is optional.'
            ));
        }

        if ($rows === []) {
            throw new LocalizedException(__('The sheet has no parts with a quantity.'));
        }

        return [$rows, $warnings, $skipped];
    }

    /**
     * The column of each known field, or null when this is not the header row.
     *
     * @param array<int, string> $cells
     * @return array<string, int>|null
     */
    private function headerColumns(array $cells): ?array
    {
        $columns = [];

        foreach ($cells as $column => $text) {
            $label = $this->normalise((string) $text);

            if ($label === '') {
                continue;
            }

            foreach (self::HEADERS as $field => $spellings) {
                if (!isset($columns[$field]) && in_array($label, $spellings, true)) {
                    $columns[$field] = (int) $column;

                    break;
                }
            }
        }

        $hasKey = isset($columns[self::SKU]) || isset($columns[self::PART_NUMBER]);

        return $hasKey && isset($columns[self::QTY]) ? $columns : null;
    }

    /**
     * Lower case, no punctuation, single spaces, and the Arabic letter forms
     * people type interchangeably folded together (أ/إ/آ → ا, ة → ه, ى → ي),
     * without tatweel or diacritics — so "الكمية:" and "الكميه" are one header.
     */
    private function normalise(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ـ' => '']);
        $text = (string) preg_replace('/[\x{064B}-\x{0652}]/u', '', $text);
        $text = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private function plain(float|string $value): string
    {
        return rtrim(rtrim(sprintf('%.4F', (float) $value), '0'), '.');
    }
}
