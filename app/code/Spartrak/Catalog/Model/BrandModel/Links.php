<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Model\BrandModel;

use Magento\Framework\Exception\LocalizedException;
use Spartrak\Catalog\Api\BrandModelLinksInterface;
use Spartrak\Catalog\Model\ResourceModel\BrandModelLink;

/**
 * @see BrandModelLinksInterface for what a link means.
 *
 * Reads are memoised for the request only. There is deliberately no
 * application-cache layer: every read is one primary-key or secondary-index
 * lookup on a table of a few hundred rows, and a cache entry would only add an
 * invalidation path to get wrong.
 */
class Links implements BrandModelLinksInterface
{
    /** @var array<int, int[]> */
    private array $modelsByBrand = [];

    /** @var array<int, int[]> */
    private array $brandsByModel = [];

    public function __construct(
        private readonly BrandModelLink $resource,
        private readonly OptionLabels $optionLabels
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getModelIds(int $brandOptionId): array
    {
        if ($brandOptionId <= 0) {
            return [];
        }

        return $this->modelsByBrand[$brandOptionId] ??= $this->resource->getModelIds($brandOptionId);
    }

    /**
     * @inheritDoc
     */
    public function getBrandIds(int $modelOptionId): array
    {
        if ($modelOptionId <= 0) {
            return [];
        }

        if (!isset($this->brandsByModel[$modelOptionId])) {
            $this->preloadModels([$modelOptionId]);
        }

        return $this->brandsByModel[$modelOptionId];
    }

    /**
     * @inheritDoc
     */
    public function preloadModels(array $modelOptionIds): void
    {
        $missing = array_values(array_filter(
            array_unique(array_map('intval', $modelOptionIds)),
            fn (int $id): bool => $id > 0 && !isset($this->brandsByModel[$id])
        ));

        if ($missing === []) {
            return;
        }

        $found = $this->resource->getBrandIdsForModels($missing);

        foreach ($missing as $id) {
            $this->brandsByModel[$id] = $found[$id] ?? [];
        }
    }

    /**
     * @inheritDoc
     */
    public function isAllowed(int $brandOptionId, int $modelOptionId): bool
    {
        if ($brandOptionId <= 0 || $modelOptionId <= 0) {
            return true;
        }

        $brands = $this->getBrandIds($modelOptionId);

        return $brands === [] || in_array($brandOptionId, $brands, true);
    }

    /**
     * @inheritDoc
     */
    public function rejectedModels(array $brandOptionIds, array $modelOptionIds): array
    {
        $brandOptionIds = self::ids($brandOptionIds);
        $modelOptionIds = self::ids($modelOptionIds);

        if ($brandOptionIds === [] || $modelOptionIds === []) {
            // No brand is no pair to check, exactly as isAllowed() has it:
            // a product with models and no brand is incomplete, not wrong,
            // and it is Magento's own required-field rule to state.
            return [];
        }

        // ONE query for the whole list, whatever its length. Without this the
        // check would be a query per model on the one screen — a sheet import
        // — where a product may carry a dozen and a sheet thousands of rows.
        $this->preloadModels($modelOptionIds);

        return array_values(array_filter(
            $modelOptionIds,
            fn (int $modelId): bool => !$this->isAllowedForAny($brandOptionIds, $modelId)
        ));
    }

    /**
     * Is this model legal beside ANY of these brands?
     *
     * The many-brand form of isAllowed(), and it reuses that method's two
     * rules rather than restating them: an unlinked model is unconstrained,
     * and a linked one needs one of its own brands present.
     *
     * @param int[] $brandOptionIds already cleaned, non-empty
     */
    private function isAllowedForAny(array $brandOptionIds, int $modelOptionId): bool
    {
        foreach ($brandOptionIds as $brandOptionId) {
            if ($this->isAllowed($brandOptionId, $modelOptionId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Positive option ids, de-duplicated, order preserved.
     *
     * @param mixed[] $ids
     * @return int[]
     */
    private static function ids(array $ids): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0
        )));
    }

    /**
     * @inheritDoc
     */
    public function getAll(): array
    {
        return $this->resource->getAll();
    }

    /**
     * @inheritDoc
     */
    public function replace(array $modelIdsByBrand): void
    {
        if ($modelIdsByBrand === []) {
            return;
        }

        $brandIds = array_map('intval', array_keys($modelIdsByBrand));
        $validBrands = $this->resource->filterOptionIds(
            $this->optionLabels->attributeId(OptionLabels::BRAND),
            $brandIds
        );

        if (count($validBrands) !== count(array_unique($brandIds))) {
            throw new LocalizedException(__('One or more brands no longer exist. Reload the page and try again.'));
        }

        $clean = [];

        foreach ($modelIdsByBrand as $brandId => $modelIds) {
            $clean[(int) $brandId] = array_values(array_unique(array_filter(
                array_map('intval', $modelIds),
                static fn (int $id): bool => $id > 0
            )));
        }

        $allModels = array_values(array_unique(array_merge([], ...array_values($clean))));

        if ($allModels !== []) {
            $validModels = $this->resource->filterOptionIds(
                $this->optionLabels->attributeId(OptionLabels::MODEL),
                $allModels
            );

            if (count($validModels) !== count($allModels)) {
                throw new LocalizedException(__('One or more models no longer exist. Reload the page and try again.'));
            }
        }

        $this->resource->replace($clean);

        $this->modelsByBrand = [];
        $this->brandsByModel = [];
    }
}
