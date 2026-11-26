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
 * The product Excel sheet's brand/model check: a row may not pair a linked
 * model with a brand it is not linked to (BrandModelLinksInterface::isAllowed).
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
                $brand = $this->effective($values, OptionLabels::BRAND, $stored[$id] ?? []);
                $model = $this->effective($values, OptionLabels::MODEL, $stored[$id] ?? []);

                if ($brand === '' || $model === '') {
                    continue;
                }

                $brandId = $this->optionLabels->find(OptionLabels::BRAND, $brand);
                $modelId = $this->optionLabels->find(OptionLabels::MODEL, $model);

                if ($brandId !== null && $modelId !== null) {
                    $pairs[] = [$rowNumber, $brand, $model, $brandId, $modelId];
                }
            }

            $this->links->preloadModels(array_column($pairs, 4));

            $brandLabels = $this->optionLabels->adminLabels(OptionLabels::BRAND);
        } catch (LocalizedException $exception) {
            // `brand` or `model` missing on this install: there is no pair to check.
            return [];
        }

        $errors = [];

        foreach ($pairs as [$rowNumber, $brand, $model, $brandId, $modelId]) {
            if ($this->links->isAllowed($brandId, $modelId)) {
                continue;
            }

            $allowed = array_map(
                static fn (int $id): string => $brandLabels[$id] ?? (string) $id,
                $this->links->getBrandIds($modelId)
            );

            $errors[] = (string) __(
                'Row %1: the model "%2" belongs to %3, not to the brand "%4". Correct the brand or the model, or link them in Catalog > Inventory > Brands & Models.',
                $rowNumber,
                $model,
                implode(', ', $allowed),
                $brand
            );
        }

        return $errors;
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
