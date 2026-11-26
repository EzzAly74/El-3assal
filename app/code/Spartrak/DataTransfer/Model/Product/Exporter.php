<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Product;

use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use Spartrak\DataTransfer\Model\AdminLanguage;
use Spartrak\DataTransfer\Model\Photo\PhotoRows;
use Spartrak\DataTransfer\Model\ExportFile;
use Spartrak\DataTransfer\Model\Xlsx\WriterFactory;

/**
 * Writes the product sheet for a set of product ids (the grid's selection).
 *
 * Every value is read by ProductValues — in the form Magento's product import
 * reads back, so the sheet round-trips unchanged when an admin edits nothing,
 * and the import can tell an edited row from an untouched one. The SKU is
 * always written as TEXT, so a numeric SKU is never shown as 1.25E+15.
 *
 * 500 products per batch — bounded memory, and one query per batch per table
 * rather than one per product.
 */
class Exporter
{
    private const BATCH = 500;

    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly ColumnSet $columnSet,
        private readonly ProductValues $productValues,
        private readonly AdminLanguage $language,
        private readonly WriterFactory $writerFactory,
        private readonly ExportFile $exportFile
    ) {
    }

    /**
     * @param int[] $productIds
     * @param int|null $storeId a store view for the store-view sheet, null for default scope
     * @return string the file name, relative to ExportFile's directory
     */
    public function export(array $productIds, ?int $storeId): string
    {
        $columns = $this->columnSet->forExport($storeId);
        $storeCode = $storeId !== null ? (string) $this->storeManager->getStore($storeId)->getCode() : '';
        $fileName = 'products_' . ($storeCode !== '' ? $storeCode . '_' : '') . date('Ymd_His') . '.xlsx';

        $writer = $this->writerFactory->create();
        $writer->open(
            $this->exportFile->absolutePath($fileName),
            (string) __('Products'),
            $this->language->isArabic()
        );
        $writer->writeRow(array_map([ColumnSet::class, 'header'], $columns), true);

        $photoUrl = $this->photoBaseUrl();

        foreach (array_chunk(array_values(array_unique(array_map('intval', $productIds))), self::BATCH) as $batch) {
            foreach ($this->productValues->forProducts($batch, $columns, $storeId, $storeCode) as $row) {
                [$row, $links] = $this->presentPhotos($row, $photoUrl);
                $writer->writeRow(array_values($row), false, $links);
            }
        }

        $writer->close();

        return $fileName;
    }

    /**
     * Photos as the content team reads them: the photo's name, a click away
     * from the photo itself — not Magento's storage path ("/o/i/x.webp")
     * repeated in four columns. A role showing the same photo as the main
     * image is left empty: on import an empty cell keeps what is there, and
     * Photo\PhotoRows reads a name back as the product's own photo of that name.
     *
     * @param array<string, string|int|float|null> $row
     * @return array{0: array<string, string|int|float|null>, 1: array<int, string>} the row, and column index => photo URL
     */
    private function presentPhotos(array $row, string $photoUrl): array
    {
        if (!array_key_exists(PhotoRows::MAIN, $row)) {
            return [$row, []];
        }

        $main = (string) $row[PhotoRows::MAIN];
        $positions = array_flip(array_keys($row));
        $links = [];

        foreach (PhotoRows::ROLES as $code) {
            $path = (string) ($row[$code] ?? '');

            if ($path === '' || ($code !== PhotoRows::MAIN && $path === $main)) {
                $row[$code] = null;

                continue;
            }

            $row[$code] = basename($path);
            $links[$positions[$code]] = $photoUrl . ltrim($path, '/');
        }

        if (($row[PhotoRows::MORE] ?? '') !== '') {
            $row[PhotoRows::MORE] = implode(', ', array_map('basename', explode(',', (string) $row[PhotoRows::MORE])));
        }

        return [$row, $links];
    }

    /**
     * Where the storefront serves product photos from (the media URL of the
     * default store view, CDN included when one is configured).
     */
    private function photoBaseUrl(): string
    {
        $store = $this->storeManager->getDefaultStoreView() ?? $this->storeManager->getStore();

        return rtrim((string) $store->getBaseUrl(UrlInterface::URL_TYPE_MEDIA), '/') . '/catalog/product/';
    }
}
