<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Model\BrandModel;

use Magento\Framework\Exception\LocalizedException;
use Spartrak\Catalog\Api\BrandModelLinksInterface;
use Spartrak\DataTransfer\Model\Product\ColumnSet;
use Spartrak\DataTransfer\Model\Product\Importer;
use Spartrak\DataTransfer\Model\Product\ProductValues;
use Spartrak\DataTransfer\Model\Product\RowValidatorInterface;

/**
 * The product Excel sheet's brand/model check: a row's models must all belong
 * to its brand (BrandModelLinksInterface::rejectedModels).
 *
 * ===========================================================================
 * THE MODEL CELL HOLDS A LIST
 * ===========================================================================
 * `model` is a multiselect since Setup\Patch\Data\AllowManyModelsPerProduct,
 * so the sheet's Model column carries "80,1104" — Magento's own multi-value
 * separator, the same one the export writes
 * (Spartrak_DataTransfer's ProductValues) and the same one its import reads
 * back. Each label is resolved and checked on its own, and the error names
 * every model that does not belong, not just the first: an admin correcting a
 * 3,000-row sheet one model per upload is the failure mode this avoids.
 *
 * ONLY ROWS THAT TOUCH THE PAIR are checked — a new product, or a row whose
 * Brand or Model cell changes. A sheet that edits prices on products whose
 * stored pair predates the links is not blocked by data it did not change; the
 * mismatch is reported the day someone edits that pair.
 *
 * The values checked are the ones the product will END UP with: the cell when
 * it has one, the stored value when the cell is empty (an empty cell keeps the
 * value), and nothing for __EMPTY__VALUE__ (which clears it).
 *
 * A label that is not an option at all is left to Magento's own import, which
 * already reports it — one problem, one message.
 */
class ProductRowValidator implements RowValidatorInterface
{
    public function __construct(
        private readonly BrandModelLinksInterface $links,
        private readonly OptionLabels $optionLabels,
        private readonly ColumnSet $columnSet,
        private readonly ProductValues $productValues
    ) {
    }

    /**
     * @inheritDoc
     */
    public function validate(array $rows, array $changes, array $productIds): array
    {
        $checked = [];
        $needStored = [];

        foreach ($rows as $index => [$rowNumber, $values]) {
            if (($values['store_view_code'] ?? '') !== ''
                || (!array_key_exists(OptionLabels::BRAND, $values) && !array_key_exists(OptionLabels::MODEL, $values))
            ) {
                continue;
            }

            $id = $productIds[mb_strtolower((string) ($values['sku'] ?? ''))] ?? null;
            $rowChanges = $changes[$index] ?? [];

            if ($id !== null && !isset($rowChanges[OptionLabels::BRAND]) && !isset($rowChanges[OptionLabels::MODEL])) {
                continue;
            }

            $checked[] = [$rowNumber, $values, $id];

            if ($id !== null
                && (($values[OptionLabels::BRAND] ?? '') === '' || ($values[OptionLabels::MODEL] ?? '') === '')
            ) {
                $needStored[] = $id;
            }
        }

        if ($checked === []) {
            return [];
        }

        try {
            $stored = $this->stored($needStored);
            $pairs = [];

            foreach ($checked as [$rowNumber, $values, $id]) {
                $brands = $this->effectiveList($values, OptionLabels::BRAND, $stored[$id] ?? []);
                $models = $this->effectiveList($values, OptionLabels::MODEL, $stored[$id] ?? []);

                if ($brands === [] || $models === []) {
                    continue;
                }

                $brandIds = $this->resolve(OptionLabels::BRAND, $brands);
                $modelIds = $this->resolve(OptionLabels::MODEL, $models);

                if ($brandIds !== [] && $modelIds !== []) {
                    $pairs[] = [$rowNumber, $brandIds, $modelIds];
                }
            }

            // ONE query for the whole sheet, before any row is judged — the
            // rest of this method then reads an in-memory map. Accumulated in
            // a loop rather than by spreading one array per row into
            // array_merge(), which on a 9,000-row sheet is 9,000 arguments.
            $everyModelId = [];

            foreach ($pairs as $pair) {
                foreach (array_keys($pair[2]) as $modelId) {
                    $everyModelId[$modelId] = $modelId;
                }
            }

            $this->links->preloadModels($everyModelId);

            $brandLabels = $this->optionLabels->adminLabels(OptionLabels::BRAND);
        } catch (LocalizedException $exception) {
            // `brand` or `model` missing on this install: there is no pair to check.
            return [];
        }

        $errors = [];

        foreach ($pairs as [$rowNumber, $brandIds, $modelIds]) {
            $rejected = $this->links->rejectedModels(array_keys($brandIds), array_keys($modelIds));

            if ($rejected === []) {
                continue;
            }

            $chosen = implode(', ', $brandIds);

            $details = array_map(
                function (int $modelId) use ($modelIds, $brandLabels): string {
                    $allowed = array_map(
                        static fn (int $id): string => $brandLabels[$id] ?? (string) $id,
                        $this->links->getBrandIds($modelId)
                    );

                    return (string) __('"%1" belongs to %2', $modelIds[$modelId], implode(', ', $allowed));
                },
                $rejected
            );

            $errors[] = (string) __(
                'Row %1: these models do not belong to any of the row\'s brands (%2): %3. '
                . 'Correct the brands or the models, or link them in Catalog > Inventory > Brands & Models.',
                $rowNumber,
                $chosen,
                implode((string) __('; '), $details)
            );
        }

        return $errors;
    }

    /**
     * The brands, or the models, the row will END UP with, as labels.
     *
     * Both cells are one string holding a list, so the whole cell decides: a
     * cell with a value replaces the stored list entirely (Magento's import
     * does not merge multiselects), an empty cell keeps it, and
     * __EMPTY__VALUE__ clears it.
     *
     * @param array<string, string> $values
     * @param array<string, string|int|float|null> $stored
     * @return string[]
     */
    private function effectiveList(array $values, string $code, array $stored): array
    {
        return ModelValues::splitLabels($this->effective($values, $code, $stored));
    }

    /**
     * Labels to option ids, keyed by id so a cell naming the same option twice
     * reports it once — with the label AS TYPED, which is what the admin has
     * to find and correct in their own sheet.
     *
     * A label that is not an option at all is skipped: Magento's own import
     * already refuses the row and names it, and two messages about one typo is
     * one message too many.
     *
     * @param string[] $labels
     * @return array<int, string> option id => label as typed
     */
    private function resolve(string $code, array $labels): array
    {
        $ids = [];

        foreach ($labels as $label) {
            $id = $this->optionLabels->find($code, $label);

            if ($id !== null) {
                $ids[$id] = $label;
            }
        }

        return $ids;
    }

    /**
     * @param array<string, string> $values
     * @param array<string, string|int|float|null> $stored
     */
    private function effective(array $values, string $code, array $stored): string
    {
        $cell = trim((string) ($values[$code] ?? ''));

        if ($cell === Importer::EMPTY_VALUE) {
            return '';
        }

        return $cell !== '' ? $cell : trim((string) ($stored[$code] ?? ''));
    }

    /**
     * The stored brand and model (admin labels) of products whose sheet row
     * leaves one of them empty — one batched read, the export's own reader.
     *
     * @param int[] $productIds
     * @return array<int, array<string, string|int|float|null>>
     */
    private function stored(array $productIds): array
    {
        $productIds = array_values(array_unique($productIds));

        if ($productIds === []) {
            return [];
        }

        $columns = array_values(array_intersect_key(
            $this->columnSet->forImport(),
            array_flip([OptionLabels::BRAND, OptionLabels::MODEL])
        ));

        if ($columns === []) {
            return [];
        }

        $stored = [];

        foreach (array_chunk($productIds, 500) as $chunk) {
            $stored += $this->productValues->forProducts($chunk, $columns, null);
        }

        return $stored;
    }
}
