<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Product;

/**
 * Does a sheet row change anything?
 *
 * A row the admin did not touch is not sent to Magento's import at all: it
 * would be validated, rewritten into half a dozen EAV tables and reindexed to
 * end up exactly as it was. Exporting the whole catalogue to fix a few prices
 * is the normal way the sheet is used, so this is most of the rows, most of
 * the time.
 *
 * Compared column by column with the sheet's own rules: an empty cell means
 * "leave it" and is never a change; the clear marker is a change only if
 * there is something to clear; numbers compare as numbers (Excel hands back
 * "1250" for 1250.0000), option labels and multiselect sets ignore case and
 * order, category ids and image lists are sets, and text ignores surrounding
 * space and line-ending style. A read-only column is never a change.
 *
 * The identity columns are not compared: the SKU is the key, store_view_code
 * picks the scope, and Magento's import keeps an existing product's attribute
 * set and type whatever the sheet says (Import\Product::_prepareRowForDb()).
 */
class RowComparator
{
    private const IDENTITY = ['sku', 'store_view_code', 'attribute_set_code', 'product_type'];

    /** Prices and quantities are stored with 4 decimals (decimal(20,6) / (12,4)). */
    private const PRECISION = 4;

    /**
     * @param array<string, string> $sheetRow column code => normalised sheet value
     * @param array<string, string|int|float|null> $current column code => stored value (ProductValues)
     * @param array<string, array{code: string, attribute: ?string, kind: string, label: string}> $columns by code
     */
    public function isUnchanged(array $sheetRow, array $current, array $columns): bool
    {
        return $this->changes($sheetRow, $current, $columns) === [];
    }

    /**
     * What the row would change — for the admin's preview, and to send only
     * changed image cells to the import.
     *
     * @param array<string, string> $sheetRow column code => normalised sheet value
     * @param array<string, string|int|float|null> $current column code => stored value; empty for a new product
     * @param array<string, array{code: string, attribute: ?string, kind: string, label: string}> $columns by code
     * @return array<string, array{0: string, 1: string}> column code => [stored value, sheet value]
     */
    public function changes(array $sheetRow, array $current, array $columns): array
    {
        $changes = [];

        foreach ($sheetRow as $code => $value) {
            if ($value === '' || in_array($code, self::IDENTITY, true) || ($columns[$code]['kind'] ?? '') === 'info') {
                continue;
            }

            $stored = $current[$code] ?? null;

            if (!$this->same($columns[$code]['kind'] ?? 'text', $value, $stored)) {
                $changes[$code] = [$stored === null ? '' : (string) $stored, $value];
            }
        }

        return $changes;
    }

    private function same(string $kind, string $sheet, string|int|float|null $stored): bool
    {
        $stored = $stored === null ? '' : (string) $stored;

        if ($sheet === Importer::EMPTY_VALUE) {
            return trim($stored) === '';
        }

        return match ($kind) {
            'number', 'status' => is_numeric($sheet) && is_numeric($stored)
                && round((float) $sheet, self::PRECISION) === round((float) $stored, self::PRECISION),
            'date' => substr($sheet, 0, 10) === substr($stored, 0, 10),
            'select' => $this->label($sheet) === $this->label($stored),
            'multiselect' => $this->labels($sheet) === $this->labels($stored),
            'categories' => $this->ids($sheet) === $this->ids($stored),
            'image' => trim($sheet) === trim($stored),
            'images' => $this->files($sheet) === $this->files($stored),
            default => $this->text($sheet) === $this->text($stored),
        };
    }

    private function label(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    /**
     * @return string[]
     */
    private function labels(string $value): array
    {
        $labels = array_values(array_filter(array_map([$this, 'label'], explode(',', $value)), 'strlen'));
        sort($labels);

        return $labels;
    }

    /**
     * @return int[]
     */
    private function ids(string $value): array
    {
        $ids = array_values(array_unique(array_map(
            'intval',
            array_filter(explode(',', $value), static fn (string $id): bool => trim($id) !== '')
        )));
        sort($ids);

        return $ids;
    }

    /**
     * File names compare exactly (a stored path is case-sensitive on disk),
     * as a set: the gallery order is the import's, not the sheet's.
     *
     * @return string[]
     */
    private function files(string $value): array
    {
        $files = array_values(array_unique(array_filter(
            array_map('trim', explode(',', $value)),
            static fn (string $file): bool => $file !== ''
        )));
        sort($files);

        return $files;
    }

    private function text(string $value): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $value));
    }
}
