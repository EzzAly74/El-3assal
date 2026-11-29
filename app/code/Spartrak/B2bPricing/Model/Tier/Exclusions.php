<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Tier;

use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\Exception\LocalizedException;
use Spartrak\B2bPricing\Model\ResourceModel\TierExclusion;

/**
 * What a tier's discount does NOT apply to.
 *
 * The admin thinks in SKUs and category names; the price engine needs ids.
 * This class is where the two meet, so neither the tier form nor the index
 * modifier has to know about the other's vocabulary.
 *
 * WHY THE SKUs ARE RESOLVED TO IDS AT SAVE TIME
 * =============================================
 * The alternative is storing the SKU string and joining on it at index time.
 * sku is a varchar: joining 8,908 products on it, inside a price-index UPDATE
 * that already carries eight attribute joins, is the one place to care. Ids
 * are what the catalogue is keyed by, and resolving at save time also means
 * an admin finds out that "ABC-123" does not exist while they are still
 * looking at the form — not months later when a discount quietly applies to
 * a product they thought they had excluded.
 */
class Exclusions
{
    /** @var array<int, int[]> expanded category ids, for the life of the request */
    private array $expandedCategories = [];

    public function __construct(
        private readonly TierExclusion $resource,
        private readonly ProductResource $productResource
    ) {
    }

    /**
     * Which of these products does this tier's discount skip?
     *
     * @param int[] $productIds
     * @return int[]
     */
    public function excludedAmong(int $tierId, array $productIds): array
    {
        return $this->resource->excludedAmong(
            $tierId,
            $productIds,
            $this->expandedCategoryIdsFor($tierId)
        );
    }

    /**
     * The excluded categories plus everything beneath them, held for the
     * request: a category page asks once per listing, not once per product.
     *
     * @return int[]
     */
    public function expandedCategoryIdsFor(int $tierId): array
    {
        if (!isset($this->expandedCategories[$tierId])) {
            $this->expandedCategories[$tierId] = $this->resource->expandedCategoryIdsFor($tierId);
        }

        return $this->expandedCategories[$tierId];
    }

    /**
     * @return int[]
     */
    public function productIdsFor(int $tierId): array
    {
        return $this->resource->productIdsFor($tierId);
    }

    /**
     * @return int[]
     */
    public function categoryIdsFor(int $tierId): array
    {
        return $this->resource->categoryIdsFor($tierId);
    }

    /**
     * The excluded SKUs, for the tier form to show back.
     *
     * @return string[]
     */
    public function skusFor(int $tierId): array
    {
        $productIds = $this->productIdsFor($tierId);

        if ($productIds === []) {
            return [];
        }

        return array_values($this->productResource->getProductsSku($productIds));
    }

    /**
     * Replace a tier's whole exclusion set.
     *
     * @param int[] $categoryIds
     * @param string[] $skus
     * @throws LocalizedException when a SKU does not exist — silently
     *         dropping it would leave the admin believing a product is
     *         excluded when it is not.
     */
    public function save(int $tierId, array $categoryIds, array $skus): void
    {
        // Resolved BEFORE anything is written, so a typo'd SKU cannot leave
        // the categories replaced and the products not.
        $productIds = $this->resolveSkus($skus);

        $this->resource->replaceCategories($tierId, $categoryIds);
        $this->resource->replaceProducts($tierId, $productIds);

        unset($this->expandedCategories[$tierId]);
    }

    /**
     * @param string[] $skus
     * @return int[]
     * @throws LocalizedException
     */
    private function resolveSkus(array $skus): array
    {
        $skus = array_values(array_filter(array_map('trim', $skus), static fn (string $s): bool => $s !== ''));

        if ($skus === []) {
            return [];
        }

        $found = $this->productResource->getProductsIdsBySkus($skus);

        // getProductsIdsBySkus() keys by the sku as STORED, which can differ
        // in case from what was typed. Compare case-insensitively so an admin
        // is not told "abc-1 does not exist" about a product called "ABC-1".
        $foundLower = [];
        foreach ($found as $sku => $id) {
            $foundLower[mb_strtolower((string) $sku)] = (int) $id;
        }

        $ids = [];
        $missing = [];

        foreach ($skus as $sku) {
            $key = mb_strtolower($sku);

            if (isset($foundLower[$key])) {
                $ids[] = $foundLower[$key];
            } else {
                $missing[] = $sku;
            }
        }

        if ($missing !== []) {
            throw new LocalizedException(
                __('No product exists with SKU: %1', implode(', ', $missing))
            );
        }

        return $ids;
    }
}
