<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Product;

use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\App\ResourceConnection;

/**
 * Which categories a product is in — the sheet's one reader AND writer of it.
 *
 * WHY BY ID, NOT BY NAME. Magento's import only takes categories as name
 * paths ("Default Category/المحرك/بستم"): it splits a path on "/", which this
 * catalogue's own names contain ("تروس فتيس / ستوليك / فخدة / سريع وبطئ"), and
 * a path it cannot match is not an error — it silently CREATES a category. It
 * also only ever adds, so a product could never be moved. An id names exactly
 * one category in any language, so the sheet carries ids; an id that does not
 * exist rejects the sheet instead of inventing a category. A read-only column
 * of name paths is exported beside the ids for the admin to read.
 *
 * A cell is the product's COMPLETE list: the links it does not name are
 * removed. That is what makes moving a product a one-cell edit.
 *
 * Batched: one query per batch to read, one insert per batch to write, never
 * one per product.
 */
class CategoryLinks
{
    private const TABLE = 'catalog_category_product';

    private const CHUNK = 1000;

    /** Level 0 is the tree's own root, which nothing is ever assigned to. */
    private const MIN_LEVEL = 1;

    /** Separator between the levels of an exported name path. */
    private const PATH_SEPARATOR = ' › ';

    /** @var array<int, array{path: string, level: int}>|null category id => tree data */
    private ?array $tree = null;

    /** @var array<int, array<int, string>> store id => category id => name */
    private array $names = [];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly CategoryCollectionFactory $categoryCollectionFactory
    ) {
    }

    /**
     * @param int[] $productIds
     * @return array<int, int[]> product id => its category ids, ascending; products in none are absent
     */
    public function forProducts(array $productIds): array
    {
        $connection = $this->resource->getConnection();
        $links = [];

        foreach (array_chunk($productIds, self::CHUNK) as $chunk) {
            $select = $connection->select()
                ->from($this->resource->getTableName(self::TABLE), ['product_id', 'category_id'])
                ->where('product_id IN (?)', $chunk, \Zend_Db::INT_TYPE)
                ->order(['product_id', 'category_id']);

            foreach ($connection->fetchAll($select) as $row) {
                $links[(int) $row['product_id']][] = (int) $row['category_id'];
            }
        }

        return $links;
    }

    public function exists(int $categoryId): bool
    {
        return isset($this->tree()[$categoryId]);
    }

    /**
     * "المحرك › بستم وشنبر وشميز › بستم" — from below the store root down.
     *
     * @param int|null $storeId the store view whose names to use, null for the default names
     */
    public function namePath(int $categoryId, ?int $storeId): string
    {
        $tree = $this->tree();

        if (!isset($tree[$categoryId])) {
            return '';
        }

        $names = $this->names($storeId ?? 0);
        $path = [];

        foreach (explode('/', $tree[$categoryId]['path']) as $id) {
            $id = (int) $id;

            if (($tree[$id]['level'] ?? 0) > self::MIN_LEVEL || $id === $categoryId) {
                $path[] = $names[$id] ?? (string) $id;
            }
        }

        return implode(self::PATH_SEPARATOR, $path);
    }

    /**
     * Makes each product's links exactly the given list, in one transaction.
     * Existing links that stay keep their position; new ones go last (0).
     *
     * @param array<int, int[]> $categoryIdsByProduct product id => its complete category id list
     */
    public function replace(array $categoryIdsByProduct): void
    {
        if ($categoryIdsByProduct === []) {
            return;
        }

        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $connection->beginTransaction();

        try {
            foreach (array_chunk($categoryIdsByProduct, self::CHUNK, true) as $chunk) {
                $current = $this->forProducts(array_keys($chunk));
                $insert = [];

                foreach ($chunk as $productId => $categoryIds) {
                    $stored = $current[$productId] ?? [];
                    $removed = array_diff($stored, $categoryIds);

                    if ($removed !== []) {
                        $connection->delete($table, [
                            'product_id = ?' => $productId,
                            'category_id IN (?)' => array_values($removed),
                        ]);
                    }

                    foreach (array_diff($categoryIds, $stored) as $categoryId) {
                        $insert[] = ['category_id' => $categoryId, 'product_id' => $productId, 'position' => 0];
                    }
                }

                if ($insert !== []) {
                    $connection->insertMultiple($table, $insert);
                }
            }

            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();

            throw $e;
        }
    }

    /**
     * @return array<int, array{path: string, level: int}>
     */
    private function tree(): array
    {
        if ($this->tree === null) {
            $connection = $this->resource->getConnection();
            $select = $connection->select()
                ->from($this->resource->getTableName('catalog_category_entity'), ['entity_id', 'path', 'level'])
                ->where('level >= ?', self::MIN_LEVEL);
            $this->tree = [];

            foreach ($connection->fetchAll($select) as $row) {
                $this->tree[(int) $row['entity_id']] = ['path' => (string) $row['path'], 'level' => (int) $row['level']];
            }
        }

        return $this->tree;
    }

    /**
     * @return array<int, string> category id => name in that store (its own, or the default)
     */
    private function names(int $storeId): array
    {
        if (!isset($this->names[$storeId])) {
            $this->names[$storeId] = [];
            $collection = $this->categoryCollectionFactory->create()
                ->setStoreId($storeId)
                ->addAttributeToSelect('name')
                ->addFieldToFilter('level', ['gteq' => self::MIN_LEVEL]);

            foreach ($collection as $category) {
                $this->names[$storeId][(int) $category->getId()] = (string) $category->getName();
            }
        }

        return $this->names[$storeId];
    }
}
