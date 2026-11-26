<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Model\BrandModel;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Spartrak\Catalog\Api\BrandModelLinksInterface;
use Spartrak\DataTransfer\Model\Xlsx\Reader;

/**
 * Reads a brand -> model sheet (SheetExporter's format) and applies it.
 *
 * ===========================================================================
 * WHAT A SHEET MEANS
 * ===========================================================================
 * One row per pair: Brand, Model. For every brand the sheet NAMES, its model
 * list becomes exactly the sheet's list — models missing from the sheet are
 * unlinked. Brands the sheet does not mention are left as they are. So a
 * re-uploaded export is a no-op, a sheet with one brand edits one brand, and
 * nothing outside the file is ever touched.
 *
 * ===========================================================================
 * BRANDS MUST EXIST, MODELS MAY BE CREATED
 * ===========================================================================
 * A brand is merchandising: it carries a logo swatch and appears in the header,
 * the home strip and /brands. Creating one from a typo in a sheet would put
 * that typo in front of every shopper, so an unknown brand is an ERROR naming
 * the row. A model is a label on a filter; a new one is added to the `model`
 * attribute (ModelOptionCreator), because a model must exist before products
 * can be imported against it.
 *
 * ===========================================================================
 * ALL OR NOTHING
 * ===========================================================================
 * Every row is checked before anything is written. One bad row and nothing
 * changes, and every problem is reported with its sheet row — the product
 * import's own policy. Only then are new models added (one save) and the links
 * replaced (one transaction). If the link write fails after the models were
 * added, the models stay; uploading the same sheet again completes it.
 */
class SheetImporter
{
    private const LOCK = 'spartrak_brand_model_import';

    /** @var array<string, string[]> column code => header aliases (normalised) */
    private const ALIASES = [
        OptionLabels::BRAND => ['brand', 'brands', 'الماركة', 'ماركة', 'البراند'],
        OptionLabels::MODEL => ['model', 'models', 'الموديل', 'موديل'],
    ];

    public function __construct(
        private readonly Reader $reader,
        private readonly OptionLabels $optionLabels,
        private readonly ModelOptionCreator $modelCreator,
        private readonly BrandModelLinksInterface $links,
        private readonly LockManagerInterface $lockManager
    ) {
    }

    /**
     * The header for a column: its label in the admin's language and its code.
     */
    public static function header(string $code): string
    {
        $label = $code === OptionLabels::BRAND ? __('Brand') : __('Model');

        return $label . ' [' . $code . ']';
    }

    /**
     * @return array{applied: bool, pairs: int, brands: int, created: string[], errors: string[]}
     * @throws LocalizedException when the file cannot be read at all
     */
    public function import(string $xlsxPath): array
    {
        if (!$this->lockManager->lock(self::LOCK, 0)) {
            throw new LocalizedException(__('Another brand/model import is running. Wait for it to finish and try again.'));
        }

        try {
            return $this->importLocked($xlsxPath);
        } finally {
            $this->lockManager->unlock(self::LOCK);
        }
    }

    /**
     * @return array{applied: bool, pairs: int, brands: int, created: string[], errors: string[]}
     * @throws LocalizedException
     */
    private function importLocked(string $xlsxPath): array
    {
        $this->optionLabels->reset();
        [$rows, $errors] = $this->readRows($xlsxPath);

        /** @var array<int, array<string, true>> $models brand id => normalised model label => true */
        $models = [];
        /** @var array<string, string> $labels normalised model label => label as typed */
        $labels = [];

        foreach ($rows as [$rowNumber, $brand, $model]) {
            $brandId = $this->optionLabels->find(OptionLabels::BRAND, $brand);

            if ($brandId === null) {
                $errors[] = $this->optionLabels->isAmbiguous(OptionLabels::BRAND, $brand)
                    ? (string) __('Row %1: more than one brand is called "%2". Rename one of them in Stores > Attributes > Product > brand.', $rowNumber, $brand)
                    : (string) __('Row %1: "%2" is not a brand. Add it in Stores > Attributes > Product > brand (with its logo) first, or correct the name.', $rowNumber, $brand);

                continue;
            }

            if ($this->optionLabels->isAmbiguous(OptionLabels::MODEL, $model)) {
                $errors[] = (string) __('Row %1: more than one model is called "%2". Rename one of them in Stores > Attributes > Product > model.', $rowNumber, $model);

                continue;
            }

            $key = OptionLabels::normalise($model);
            $models[$brandId][$key] = true;
            $labels[$key] ??= $model;
        }

        if ($errors !== []) {
            return ['applied' => false, 'pairs' => 0, 'brands' => 0, 'created' => [], 'errors' => $this->sorted($errors)];
        }

        $missing = [];
        $ids = [];

        foreach ($labels as $key => $label) {
            $id = $this->optionLabels->find(OptionLabels::MODEL, $label);

            if ($id === null) {
                $missing[$key] = $label;
            } else {
                $ids[$key] = $id;
            }
        }

        $ids += $this->modelCreator->create(array_values($missing));
        $modelIdsByBrand = [];
        $pairs = 0;

        foreach ($models as $brandId => $keys) {
            foreach (array_keys($keys) as $key) {
                $modelIdsByBrand[$brandId][] = $ids[$key];
                $pairs++;
            }
        }

        $this->links->replace($modelIdsByBrand);

        return [
            'applied' => true,
            'pairs' => $pairs,
            'brands' => count($modelIdsByBrand),
            'created' => array_values($missing),
            'errors' => [],
        ];
    }

    /**
     * @return array{0: array<int, array{0: int, 1: string, 2: string}>, 1: string[]}
     *         [row number, brand cell, model cell] rows, and errors
     * @throws LocalizedException
     */
    private function readRows(string $xlsxPath): array
    {
        $columns = null;
        $rows = [];
        $errors = [];
        $seen = [];

        foreach ($this->reader->read($xlsxPath) as $rowNumber => $cells) {
            $cells = array_map(static fn ($cell): string => trim((string) $cell), $cells);

            if (implode('', $cells) === '') {
                continue;
            }

            if ($columns === null) {
                $columns = $this->resolveHeader($cells);

                continue;
            }

            $brand = $cells[$columns[OptionLabels::BRAND]] ?? '';
            $model = $cells[$columns[OptionLabels::MODEL]] ?? '';

            if ($brand === '' || $model === '') {
                $errors[] = (string) __('Row %1: both the brand and the model are needed.', $rowNumber);

                continue;
            }

            // The same pair twice is harmless; keep the first silently.
            $pairKey = OptionLabels::normalise($brand) . '|' . OptionLabels::normalise($model);

            if (isset($seen[$pairKey])) {
                continue;
            }

            $seen[$pairKey] = true;
            $rows[] = [(int) $rowNumber, $brand, $model];
        }

        if ($columns === null || ($rows === [] && $errors === [])) {
            throw new LocalizedException(__('The sheet has no brand/model rows to import.'));
        }

        return [$rows, $errors];
    }

    /**
     * @param array<int, string> $cells
     * @return array<string, int> column code => 0-based column index
     * @throws LocalizedException
     */
    private function resolveHeader(array $cells): array
    {
        $found = [];

        foreach ($cells as $index => $cell) {
            $normalised = OptionLabels::normalise($cell);

            foreach (self::ALIASES as $code => $aliases) {
                $named = str_contains($normalised, '[' . $code . ']')
                    || in_array($normalised, $aliases, true)
                    || $normalised === OptionLabels::normalise((string) __($code === OptionLabels::BRAND ? 'Brand' : 'Model'));

                if ($named && !isset($found[$code])) {
                    $found[$code] = (int) $index;
                }
            }
        }

        if (!isset($found[OptionLabels::BRAND], $found[OptionLabels::MODEL])) {
            throw new LocalizedException(__(
                'The first row must name two columns: %1 and %2.',
                self::header(OptionLabels::BRAND),
                self::header(OptionLabels::MODEL)
            ));
        }

        return $found;
    }

    /**
     * @param string[] $errors
     * @return string[]
     */
    private function sorted(array $errors): array
    {
        $errors = array_values(array_unique($errors));
        sort($errors, SORT_NATURAL);

        return $errors;
    }
}
