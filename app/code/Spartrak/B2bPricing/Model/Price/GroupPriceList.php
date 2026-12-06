<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Price;

use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;

/**
 * What one customer group pays for a list of SKUs, outside the storefront.
 *
 * For Spartrak_Rfq's sheet import: the sales team uploads the parts a
 * business account asked for, and every line must carry exactly the price
 * that account would see — its audience price (company / distributor), its
 * tier percentage, the tier's exclusions, and the single list price struck
 * against it. That rule lives in Projector; this class only loads the
 * products it needs, in ONE collection query for the whole sheet, and asks
 * Projector::figuresFor(), so the quotation and the cart cannot disagree.
 *
 * Nothing is projected onto the products and nothing is saved: the figures
 * are returned as plain arrays.
 */
class GroupPriceList
{
    /** Product collections are chunked so a very long sheet stays one query per chunk. */
    private const CHUNK = 1000;

    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly Projector $projector
    ) {
    }

    /**
     * @param string[] $skus
     * @return array<string, array{product_id: int, sku: string, name: string, original: float|null, final: float|null}>
     *         keyed by the lower-cased SKU (SKUs are case-insensitive in the catalogue).
     *         A SKU that matches no product is absent; a product that has no
     *         price of its own (no list price, or a composite type priced by
     *         its children) is present with null figures, so the caller can
     *         tell "not in the catalogue" from "in the catalogue, not priced".
     */
    public function forSkus(array $skus, int $customerGroupId, int $storeId): array
    {
        $wanted = [];

        foreach ($skus as $sku) {
            $sku = trim((string) $sku);

            if ($sku !== '') {
                $wanted[mb_strtolower($sku)] = $sku;
            }
        }

        $prices = [];

        foreach (array_chunk(array_values($wanted), self::CHUNK) as $chunk) {
            $collection = $this->collectionFactory->create();
            $collection->setStoreId($storeId);
            $collection->addStoreFilter($storeId);
            $collection->addAttributeToSelect(array_merge(
                ['name', 'price', 'special_price', 'special_from_date', 'special_to_date'],
                array_map([Audience::class, 'priceAttribute'], Audience::all())
            ));
            $collection->addAttributeToFilter('sku', ['in' => $chunk]);

            $figures = $this->projector->figuresFor($collection, $customerGroupId);

            foreach ($collection as $product) {
                $productId = (int) $product->getId();
                $sku = (string) $product->getSku();
                $prices[mb_strtolower($sku)] = [
                    'product_id' => $productId,
                    'sku' => $sku,
                    'name' => (string) $product->getName(),
                    'original' => $figures[$productId]['original'] ?? null,
                    'final' => $figures[$productId]['final'] ?? null,
                ];
            }
        }

        return $prices;
    }
}
