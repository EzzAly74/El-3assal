<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Product;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\ResourceModel\Product\Gallery;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;

/**
 * A product's gallery images — read for the sheet, and pruned when the
 * sheet's "More images" cell no longer lists one.
 *
 * Magento's import only ever ADDS gallery images; it has no way to take one
 * away. This removes exactly the images a sheet cell dropped, and never an
 * image the product still uses as its main, small, thumbnail or swatch image
 * (the caller passes those as kept). The image file stays on disk, as it does
 * when an image is removed in the product form: another product, or an order
 * history, may still show it.
 *
 * Batched: one query per batch of products, all removals in one transaction.
 */
class GalleryLinks
{
    private const CHUNK = 1000;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly MetadataPool $metadataPool
    ) {
    }

    /**
     * @param int[] $productIds
     * @return array<int, string[]> product id => its gallery image paths ("/a/b/x.jpg"), in gallery order
     */
    public function forProducts(array $productIds): array
    {
        $images = [];

        foreach ($this->rows($productIds) as $row) {
            $images[(int) $row['product_id']][] = (string) $row['value'];
        }

        return $images;
    }

    /**
     * @param array<int, string[]> $pathsByProduct product id => the gallery image paths to take off it
     */
    public function remove(array $pathsByProduct): void
    {
        $pathsByProduct = array_filter($pathsByProduct);

        if ($pathsByProduct === []) {
            return;
        }

        $connection = $this->resource->getConnection();
        $linkField = $this->linkField();
        $toEntity = $this->resource->getTableName(Gallery::GALLERY_VALUE_TO_ENTITY_TABLE);
        $values = $this->resource->getTableName(Gallery::GALLERY_VALUE_TABLE);
        $main = $this->resource->getTableName(Gallery::GALLERY_TABLE);
        $connection->beginTransaction();

        try {
            foreach ($this->rows(array_keys($pathsByProduct)) as $row) {
                $productId = (int) $row['product_id'];

                if (!in_array((string) $row['value'], $pathsByProduct[$productId], true)) {
                    continue;
                }

                $valueId = (int) $row['value_id'];
                $linkId = (int) $row['link_id'];
                $connection->delete($toEntity, ['value_id = ?' => $valueId, "$linkField = ?" => $linkId]);
                $connection->delete($values, ['value_id = ?' => $valueId, "$linkField = ?" => $linkId]);

                // The same stored image can be shared by several products.
                $stillUsed = (int) $connection->fetchOne(
                    $connection->select()->from($toEntity, ['COUNT(*)'])->where('value_id = ?', $valueId)
                );

                if ($stillUsed === 0) {
                    $connection->delete($main, ['value_id = ?' => $valueId]);
                }
            }

            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();

            throw $e;
        }
    }

    /**
     * @param int[] $productIds
     * @return array<int, array{product_id: string, link_id: string, value_id: string, value: string}>
     */
    private function rows(array $productIds): array
    {
        $connection = $this->resource->getConnection();
        $linkField = $this->linkField();
        $rows = [];

        foreach (array_chunk($productIds, self::CHUNK) as $chunk) {
            $select = $connection->select()
                ->from(['p' => $this->resource->getTableName('catalog_product_entity')], [
                    'product_id' => 'p.entity_id',
                    'link_id' => "p.$linkField",
                ])
                ->join(
                    ['e' => $this->resource->getTableName(Gallery::GALLERY_VALUE_TO_ENTITY_TABLE)],
                    "e.$linkField = p.$linkField",
                    []
                )
                ->join(
                    ['g' => $this->resource->getTableName(Gallery::GALLERY_TABLE)],
                    'g.value_id = e.value_id',
                    ['value_id', 'value']
                )
                ->joinLeft(
                    ['v' => $this->resource->getTableName(Gallery::GALLERY_VALUE_TABLE)],
                    "v.value_id = g.value_id AND v.$linkField = p.$linkField AND v.store_id = 0",
                    []
                )
                ->where('p.entity_id IN (?)', $chunk, \Zend_Db::INT_TYPE)
                ->where('g.media_type = ?', 'image')
                ->order(['p.entity_id', 'v.position', 'g.value_id']);

            foreach ($connection->fetchAll($select) as $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private function linkField(): string
    {
        return $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();
    }
}
