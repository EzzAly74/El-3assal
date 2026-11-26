<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Photo;

use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Spartrak\DataTransfer\Model\Product\ColumnSet;
use Spartrak\DataTransfer\Model\Product\ProductValues;

/**
 * Brings an upload's photos into the sheet rows, by PhotoRows' rules, with
 * the catalogue lookups those rules need.
 *
 * A photo for a product the sheet does not list gets a row of its own, so
 * photos can be uploaded with no sheet at all. Every row that touches an
 * image is resolved against the product's stored images (ProductValues, one
 * batch at a time), and what it removes is returned to be applied once the
 * import has succeeded.
 */
class PhotoMerger
{
    private const BATCH = 500;

    public function __construct(
        private readonly PhotoRows $photoRows,
        private readonly ProductValues $productValues,
        private readonly ColumnSet $columnSet,
        private readonly ProductResource $productResource,
        private readonly IdenticalPhotos $identicalPhotos
    ) {
    }

    /**
     * @param array<int, string> $header column index => import code
     * @param array<int, array{0: int, 1: array<string, string>}> $rows [sheet row number (0 for a photo-only row), values]
     * @param array<string, string> $photoFiles the upload's photos: lower-cased name => absolute path
     * @return array{header: array<int, string>, rows: array<int, array{0: int, 1: array<string, string>}>, errors: string[], remove: array<string, string[]>}
     *         remove: SKU => stored image paths to take off it after the import
     */
    public function merge(array $header, array $rows, array $photoFiles): array
    {
        $photoNames = array_values(array_map('basename', $photoFiles));
        $knownSkus = $this->knownSkus($rows, $photoNames);
        $match = $this->photoRows->match($photoNames, $knownSkus, $this->namedInSheet($rows));
        $errors = [];

        foreach ($match['unmatched'] as $name) {
            $errors[] = (string) __(
                'The photo "%1" matches no product. Name it after the product\'s SKU (for example 0001.jpg, or 0001-2.jpg / 0001_2.jpg for a gallery photo), or leave it out.',
                $name
            );
        }

        $hasImageColumn = array_intersect($header, [...PhotoRows::ROLES, PhotoRows::MORE, PhotoRows::ALT]) !== [];

        if ($match['bySku'] === [] && !$hasImageColumn) {
            return ['header' => $header, 'rows' => $rows, 'errors' => $errors, 'remove' => []];
        }

        foreach ([...PhotoRows::ROLES, PhotoRows::MORE] as $code) {
            if (!in_array($code, $header, true)) {
                $header[] = $code;
            }
        }

        // Every default-scope row that touches an image, and a new row for a
        // photographed product the sheet does not list.
        $touched = [];
        $listed = [];

        foreach ($rows as $index => [$rowNumber, $values]) {
            if (($values['store_view_code'] ?? '') !== '') {
                // A product has one set of photos; a store view cannot have its own.
                if ($this->touchesImages($values)) {
                    $errors[] = $this->where($rowNumber, $values['sku'])
                        . (string) __('photos can only be set on the main sheet, not a store view sheet. Clear the image cells in this row.');
                }

                continue;
            }

            $sku = mb_strtolower($values['sku']);
            $listed[$sku] = true;

            if (isset($match['bySku'][$knownSkus[$sku] ?? '']) || $this->touchesImages($values)) {
                $touched[$index] = $knownSkus[$sku] ?? $values['sku'];
            }
        }

        foreach (array_keys($match['bySku']) as $sku) {
            if (!isset($listed[mb_strtolower((string) $sku)])) {
                $rows[] = [0, ['sku' => (string) $sku]];
                $touched[array_key_last($rows)] = (string) $sku;
            }
        }

        $current = $this->currentImages(array_values($touched));
        $uploaded = [];

        foreach ($photoNames as $name) {
            $uploaded[mb_strtolower($name)] = $name;
        }

        $identical = $this->identicalPhotos->find($photoFiles, $current);
        $remove = [];

        foreach ($touched as $index => $sku) {
            [$rowNumber, $values] = $rows[$index];
            $result = $this->photoRows->applyToRow(
                $values,
                $match['bySku'][$sku] ?? ['main' => [], 'gallery' => []],
                $uploaded,
                $current[mb_strtolower($sku)] ?? [],
                $identical
            );

            $rows[$index] = [$rowNumber, $result['values']];

            foreach ($result['errors'] as $error) {
                $errors[] = $this->where($rowNumber, $sku) . $error;
            }

            if ($result['remove'] !== []) {
                $remove[$sku] = $result['remove'];
            }
        }

        return ['header' => $header, 'rows' => $rows, 'errors' => $errors, 'remove' => $remove];
    }

    /**
     * "Row 12: " for a sheet row, "SKU 0001: " for a photo-only one.
     */
    public function where(int $rowNumber, string $sku): string
    {
        return $rowNumber > 0
            ? (string) __('Row %1', $rowNumber) . ': '
            : (string) __('SKU %1', $sku) . ': ';
    }

    /**
     * Every file name an image cell of the sheet gives ("front-0003.png").
     *
     * @param array<int, array{0: int, 1: array<string, string>}> $rows
     * @return array<string, true> lower-cased name => true
     */
    private function namedInSheet(array $rows): array
    {
        $names = [];

        foreach ($rows as [, $values]) {
            foreach ([...PhotoRows::ROLES, PhotoRows::MORE] as $code) {
                foreach (explode(',', $values[$code] ?? '') as $name) {
                    $name = trim($name);

                    if ($name !== '' && !str_starts_with($name, '/')) {
                        $names[mb_strtolower($name)] = true;
                    }
                }
            }
        }

        return $names;
    }

    /**
     * @param array<string, string> $values
     */
    private function touchesImages(array $values): bool
    {
        foreach ([...PhotoRows::ROLES, PhotoRows::MORE, PhotoRows::ALT] as $code) {
            if (($values[$code] ?? '') !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * The sheet's SKUs, and the catalogue's SKUs a photo name could mean
     * ("0001.jpg" → 0001; "0001-2.jpg" → 0001-2 or 0001; "0001_2.jpg" → 0001_2 or 0001).
     *
     * @param array<int, array{0: int, 1: array<string, string>}> $rows
     * @param string[] $photoNames
     * @return array<string, string> lower-cased SKU => SKU
     */
    private function knownSkus(array $rows, array $photoNames): array
    {
        $known = [];

        foreach ($rows as [, $values]) {
            $known[mb_strtolower($values['sku'])] = $values['sku'];
        }

        $candidates = [];

        foreach ($photoNames as $name) {
            $stem = pathinfo($name, PATHINFO_FILENAME);
            $candidates[] = $stem;

            if (preg_match(PhotoRows::GALLERY_STEM, $stem, $m) === 1) {
                $candidates[] = $m[1];
            }
        }

        foreach (array_chunk(array_values(array_unique($candidates)), 1000) as $chunk) {
            foreach (array_keys($this->productResource->getProductsIdsBySkus($chunk)) as $sku) {
                $known[mb_strtolower((string) $sku)] ??= (string) $sku;
            }
        }

        return $known;
    }

    /**
     * @param string[] $skus
     * @return array<string, array<string, string>> lower-cased SKU => role code => path, and PhotoRows::MORE => "a,b"
     */
    private function currentImages(array $skus): array
    {
        $ids = [];

        foreach (array_chunk(array_values(array_unique($skus)), 1000) as $chunk) {
            foreach ($this->productResource->getProductsIdsBySkus($chunk) as $sku => $id) {
                $ids[(int) $id] = mb_strtolower((string) $sku);
            }
        }

        $columns = array_values(array_intersect_key(
            $this->columnSet->forImport(),
            array_flip(['sku', ...PhotoRows::ROLES, PhotoRows::MORE])
        ));
        $current = [];

        foreach (array_chunk(array_keys($ids), self::BATCH) as $batch) {
            foreach ($this->productValues->forProducts($batch, $columns, null) as $id => $values) {
                $current[$ids[$id]] = array_map(
                    static fn (string|int|float|null $value): string => (string) $value,
                    array_diff_key($values, ['sku' => true])
                );
            }
        }

        return $current;
    }
}
