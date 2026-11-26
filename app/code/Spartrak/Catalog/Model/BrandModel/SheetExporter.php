<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Model\BrandModel;

use Magento\Framework\Exception\LocalizedException;
use Spartrak\Catalog\Api\BrandModelLinksInterface;
use Spartrak\DataTransfer\Model\AdminLanguage;
use Spartrak\DataTransfer\Model\ExportFile;
use Spartrak\DataTransfer\Model\Xlsx\Writer;

/**
 * Every brand -> model link as an .xlsx: one row per pair, two columns, the
 * options' ADMIN labels — the same values the product sheet carries, so one
 * vocabulary runs through both files.
 *
 * Headers carry their code ("الماركة [brand]"), the product sheet's own
 * convention: the label is for the reader, the bracketed code is what
 * SheetImporter matches, so a sheet exported in Arabic imports in English and
 * vice versa.
 *
 * Rows follow the admin's option order for brands, then for models, so the
 * file reads the way the attribute screens do.
 */
class SheetExporter
{
    public function __construct(
        private readonly BrandModelLinksInterface $links,
        private readonly OptionLabels $optionLabels,
        private readonly Writer $writer,
        private readonly ExportFile $exportFile,
        private readonly AdminLanguage $language
    ) {
    }

    /**
     * @return string the file name, ready for ExportFile::download()
     * @throws LocalizedException
     */
    public function export(): string
    {
        $fileName = 'brand-models-' . date('Ymd-His') . '.xlsx';
        $brandLabels = $this->optionLabels->adminLabels(OptionLabels::BRAND);
        $modelLabels = $this->optionLabels->adminLabels(OptionLabels::MODEL);
        $modelOrder = array_flip(array_keys($modelLabels));
        $all = $this->links->getAll();

        $this->writer->open($this->exportFile->absolutePath($fileName), (string) __('Brand models'), $this->language->isArabic());
        $this->writer->writeRow(
            [SheetImporter::header('brand'), SheetImporter::header('model')],
            true
        );

        foreach ($brandLabels as $brandId => $brandLabel) {
            $modelIds = $all[$brandId] ?? [];
            usort($modelIds, static fn (int $a, int $b): int => ($modelOrder[$a] ?? PHP_INT_MAX) <=> ($modelOrder[$b] ?? PHP_INT_MAX));

            foreach ($modelIds as $modelId) {
                if (!isset($modelLabels[$modelId])) {
                    continue;
                }

                // Strings, never numbers: "4.236" or "080" must survive Excel.
                $this->writer->writeRow([(string) $brandLabel, (string) $modelLabels[$modelId]]);
            }
        }

        $this->writer->close();

        return $fileName;
    }
}
